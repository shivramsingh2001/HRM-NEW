<?php

namespace Tests\Feature;

use App\Models\FinanceMember;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FeatureService;
use App\Services\Finance\FinanceAccess;
use App\Services\Finance\FinanceSettings;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Finance module plan, Phase 2 — finance access on top of the role, the finance
 * team page and the company settings. Dev DB, everything rolled back.
 */
class FinanceTeamTest extends TestCase
{
    private int $tenantId;

    private User $admin;

    /** @var \Illuminate\Support\Collection<int, User> */
    private $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenantId = (int) DB::table('users')->where('status', 1)->where('role', 'employee')->whereNotNull('tenant_id')
            ->whereIn('tenant_id', DB::table('users')->where('role', 'admin')->where('status', 1)->select('tenant_id'))
            ->groupBy('tenant_id')->havingRaw('COUNT(*) >= 4')->orderBy('tenant_id')->value('tenant_id');
        app()->instance('current_tenant', Tenant::findOrFail($this->tenantId));
        DB::beginTransaction();
        FinanceMember::where('tenant_id', $this->tenantId)->delete();
        $this->admin = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'admin')->where('status', 1)->firstOrFail();
        $this->staff = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'employee')->where('status', 1)->orderBy('id')->take(4)->get();
        $this->feature(true);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        app(FeatureService::class)->bust($this->tenantId);
        parent::tearDown();
    }

    private function feature(bool $on): void
    {
        DB::table('tenant_feature_overrides')->updateOrInsert(['tenant_id' => $this->tenantId, 'feature_key' => 'finance_module'], ['is_enabled' => $on, 'overridden_by' => 1]);
        app(FeatureService::class)->bust($this->tenantId);
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['tenant_id' => $this->tenantId]);
    }

    private function member(int $i, array $extra = []): FinanceMember
    {
        return FinanceMember::create($extra + ['tenant_id' => $this->tenantId, 'user_id' => $this->staff[$i]->id, 'level' => 'employee', 'status' => 'active']);
    }

    /** The sidebar entry (the page's Back button may also point at this URL). */
    private function menuLink(): string
    {
        return 'class="nxl-link" href="'.route('finance.team.index').'"';
    }

    /** @return array<string, bool> */
    private function abilities(User $user): array
    {
        return collect(FinanceAccess::ABILITIES)->mapWithKeys(fn ($a) => [$a => app(FinanceAccess::class)->can($user, $a)])->all();
    }

    public function test_the_module_is_off_by_default_and_closes_everything(): void
    {
        $this->assertFalse(config('features.finance_module.default'));
        $this->member(0, ['level' => 'manager']);
        $this->feature(false);

        $this->assertNotContains(true, $this->abilities($this->admin));
        $this->assertNotContains(true, $this->abilities($this->staff[0]));
        $this->as($this->admin)->get(route('finance.team.index'))->assertRedirect(route('dashboard'));
        $this->as($this->admin)->get(route('holiday.index'))->assertDontSee($this->menuLink(), false);
    }

    public function test_what_each_level_may_do(): void
    {
        $this->member(0, ['level' => 'manager']);
        $this->member(1);
        $this->member(2, ['can_view_salary' => true, 'can_settle' => true, 'can_export' => true]);
        $all = array_fill_keys(FinanceAccess::ABILITIES, true);
        $none = array_fill_keys(FinanceAccess::ABILITIES, false);

        $this->assertSame($all, $this->abilities($this->admin));
        $this->assertSame(['settings' => false] + $all, ['settings' => false] + $this->abilities($this->staff[0]));
        $this->assertFalse(app(FinanceAccess::class)->can($this->staff[0], 'settings'));
        $this->assertEquals(['access' => true, 'view_expense' => true] + $none, $this->abilities($this->staff[1]));
        $this->assertEquals(['assign' => false, 'reverse' => false, 'pay_direct' => false, 'manage_team' => false, 'settings' => false] + $all, $this->abilities($this->staff[2]));
        $this->assertSame($none, $this->abilities($this->staff[3]));

        $this->staff[0]->role = 'hr';
        $this->assertSame($none, $this->abilities($this->staff[0]), 'HR prepares salaries, so finance access stops');
        FinanceMember::where('user_id', $this->staff[1]->id)->first()->update(['status' => 'inactive']);
        $this->assertSame($none, $this->abilities($this->staff[1]));
    }

    public function test_only_admin_and_finance_manager_reach_the_page_and_menu(): void
    {
        $this->member(0, ['level' => 'manager']);
        $this->member(1);
        $url = route('finance.team.index');

        $this->as($this->admin)->get($url)->assertOk()->assertSee('Finance Settings')->assertSee('Finance Manager — full finance access');
        $this->as($this->staff[0])->get($url)->assertOk()->assertSee('Finance Team')
            ->assertDontSee('Finance Settings')->assertDontSee('Finance Manager — full finance access')->assertSee('Admin only');
        foreach ([1, 3] as $i) {
            $this->as($this->staff[$i])->get($url)->assertRedirect(route('dashboard'));
            $this->as($this->staff[$i])->postJson(route('finance.team.store'), ['user_id' => $this->staff[2]->id, 'level' => 'employee'])->assertForbidden();
        }
        $this->as($this->staff[0])->get(route('holiday.index'))->assertSee($this->menuLink(), false);
        $this->as($this->staff[3])->get(route('holiday.index'))->assertDontSee($this->menuLink(), false);
    }

    public function test_admin_builds_the_team_and_each_change_is_audited(): void
    {
        $this->as($this->admin)->postJson(route('finance.team.store'), ['user_id' => $this->staff[0]->id, 'level' => 'manager'])->assertOk();
        $this->postJson(route('finance.team.store'), ['user_id' => $this->staff[1]->id, 'level' => 'employee',
            'finance_manager_id' => $this->staff[0]->id, 'can_view_salary' => 1])->assertOk();

        $employee = FinanceMember::where('user_id', $this->staff[1]->id)->firstOrFail();
        $this->assertSame([$this->staff[0]->id, true, false], [(int) $employee->finance_manager_id, $employee->can_view_salary, $employee->can_settle]);
        $this->assertSame('employee', $this->staff[1]->fresh()->role, 'the normal role is untouched');
        $this->postJson(route('finance.team.store'), ['user_id' => $this->staff[1]->id, 'level' => 'employee'])->assertStatus(422);
        $this->postJson(route('finance.team.store'), ['user_id' => $this->admin->id, 'level' => 'employee'])->assertStatus(422);

        $this->postJson(route('finance.team.update', $employee->id), ['level' => 'employee', 'can_settle' => 1])->assertOk();
        $employee->refresh();
        $this->assertSame([null, false, true], [$employee->finance_manager_id, $employee->can_view_salary, $employee->can_settle]);
        $this->assertSame(2, DB::table('audit_logs')->where('entity_type', 'finance_members')->where('entity_id', $employee->id)
            ->whereIn('action', ['finance_member.created', 'finance_member.updated'])->count());
    }

    public function test_a_finance_manager_cannot_create_or_change_managers(): void
    {
        $self = $this->member(0, ['level' => 'manager']);
        $other = $this->member(1, ['level' => 'manager']);
        $employee = $this->member(2);
        $this->as($this->staff[0]);

        $this->postJson(route('finance.team.store'), ['user_id' => $this->staff[3]->id, 'level' => 'manager'])->assertStatus(422);
        $this->postJson(route('finance.team.update', $employee->id), ['level' => 'manager'])->assertStatus(422);
        $this->postJson(route('finance.team.update', $other->id), ['level' => 'employee'])->assertStatus(422);
        $this->postJson(route('finance.team.status', $other->id), ['status' => 'inactive'])->assertStatus(422);
        $this->postJson(route('finance.team.status', $self->id), ['status' => 'inactive'])->assertStatus(422);
        $this->put(route('finance.settings.update'), ['allow_same_person' => 1])->assertRedirect(route('dashboard'));

        $this->postJson(route('finance.team.store'), ['user_id' => $this->staff[3]->id, 'level' => 'employee'])->assertOk();
        $this->postJson(route('finance.team.status', $employee->id), ['status' => 'inactive'])->assertOk();
        $this->assertSame(['manager', 'active'], [$other->fresh()->level, $other->fresh()->status]);
    }

    public function test_reporting_line_must_be_a_working_manager_and_is_released_with_them(): void
    {
        $manager = $this->member(0, ['level' => 'manager']);
        $employee = $this->member(1, ['finance_manager_id' => $this->staff[0]->id]);
        $this->as($this->admin);

        $this->postJson(route('finance.team.update', $employee->id), ['level' => 'employee', 'finance_manager_id' => $this->staff[3]->id])->assertStatus(422);
        $this->assertSame($this->staff[0]->id, (int) $employee->fresh()->finance_manager_id);

        $this->postJson(route('finance.team.status', $manager->id), ['status' => 'inactive'])->assertOk();
        $this->assertNull($employee->fresh()->finance_manager_id);
    }

    public function test_another_companys_people_and_rows_are_out_of_reach(): void
    {
        $stranger = User::withoutGlobalScopes()->where('tenant_id', '!=', $this->tenantId)->where('role', 'employee')->where('status', 1)->firstOrFail();
        $row = DB::table('finance_members')->insertGetId(['tenant_id' => $stranger->tenant_id, 'user_id' => $stranger->id, 'level' => 'employee', 'status' => 'active']);
        $this->as($this->admin);

        $this->postJson(route('finance.team.store'), ['user_id' => $stranger->id, 'level' => 'employee'])->assertStatus(422);
        $this->postJson(route('finance.team.status', $row), ['status' => 'inactive'])->assertNotFound();
        $this->assertSame('active', DB::table('finance_members')->where('id', $row)->value('status'));
    }

    public function test_settings_keep_the_other_company_settings_and_refuse_a_past_start(): void
    {
        $tenant = Tenant::find($this->tenantId);
        $tenant->forceFill(['settings' => ['daily_summary_email' => ['enabled' => true]]])->save();
        $this->as($this->admin);
        $month = now()->format('Y-m');

        $this->put(route('finance.settings.update'), ['start_month' => '2020-01'])->assertSessionHasErrors('start_month');
        $this->put(route('finance.settings.update'), ['start_month' => $month, 'allow_same_person' => 1])->assertSessionHasNoErrors();
        $tenant->refresh();
        $this->assertSame(['start_month' => $month, 'allow_same_person' => true], app(FinanceSettings::class)->for($tenant));
        $this->assertTrue($tenant->settings['daily_summary_email']['enabled']);

        // A saved month stays valid later on; clearing it is allowed.
        $this->travel(3)->months();
        $this->put(route('finance.settings.update'), ['start_month' => $month])->assertSessionHasNoErrors();
        $this->put(route('finance.settings.update'), ['start_month' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['start_month' => null, 'allow_same_person' => false], app(FinanceSettings::class)->for($tenant->fresh()));
    }
}
