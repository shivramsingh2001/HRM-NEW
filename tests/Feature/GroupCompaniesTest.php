<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Company\GroupCompanies;
use App\Services\FeatureService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Company → Group Companies (phase 1: setup). Shared dev DB, everything rolled back. */
class GroupCompaniesTest extends TestCase
{
    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $tenantId = (int) DB::table('users')->where('status', 1)->where('role', 'employee')->whereNotNull('tenant_id')
            ->whereIn('tenant_id', DB::table('users')->where('role', 'admin')->where('status', 1)->select('tenant_id'))
            ->groupBy('tenant_id')->havingRaw('COUNT(*) >= 5')->orderBy('tenant_id')->value('tenant_id');
        $this->tenant = Tenant::findOrFail($tenantId);
        app()->instance('current_tenant', $this->tenant);
        DB::beginTransaction();
        $this->spy(AuditLogger::class);
        $this->feature(true);
        $this->admin = User::where('role', 'admin')->where('status', 1)->firstOrFail();
        $this->actingAs($this->admin)->withSession(['tenant_id' => $tenantId]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        app(FeatureService::class)->bust((int) $this->tenant->id);
        parent::tearDown();
    }

    private function feature(bool $on): void
    {
        $by = DB::table('super_admins')->value('id');
        DB::table('tenant_feature_overrides')->updateOrInsert(['tenant_id' => $this->tenant->id, 'feature_key' => 'group_companies'], ['is_enabled' => $on, 'overridden_by' => $by]);
        app(FeatureService::class)->bust((int) $this->tenant->id);
    }

    /** @param array<string, mixed> $data */
    private function add(array $data = []): TestResponse
    {
        return $this->postJson(route('group-company.store'), $data + ['name' => 'PHPUnit Group Co', 'address' => 'Plot 1', 'state' => 'Maharashtra']);
    }

    private function made(): Company
    {
        return Company::where('name', 'PHPUnit Group Co')->firstOrFail();
    }

    public function test_list_shows_the_main_company_with_the_tenants_own_details(): void
    {
        Company::where('tenant_id', $this->tenant->id)->where('isdefault', 1)->firstOrFail()->forceFill(['name' => 'PHPUnit stale name'])->saveQuietly();
        $this->get(route('group-company.index'))->assertOk()->assertSee($this->tenant->company_name)->assertSee('Main')->assertDontSee('PHPUnit stale name');
        $this->assertSame('PHPUnit stale name', Company::where('tenant_id', $this->tenant->id)->where('isdefault', 1)->value('name'), 'showing the list saves nothing');
    }

    public function test_an_old_tenant_without_a_company_row_gets_its_main_one_once(): void
    {
        DB::table('companies')->where('tenant_id', $this->tenant->id)->delete();
        $this->get(route('group-company.index'))->assertOk();
        $this->get(route('group-company.index'))->assertOk();
        $this->assertSame(1, Company::where('tenant_id', $this->tenant->id)->count());
        $this->assertTrue(Company::where('tenant_id', $this->tenant->id)->firstOrFail()->isdefault);
    }

    public function test_add_and_edit_with_logo_and_numbers(): void
    {
        Storage::fake(file_storage()->diskName('tenant_logo'));
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $this->post(route('group-company.store'), ['name' => 'PHPUnit Group Co', 'address' => 'Plot 1', 'state' => 'Maharashtra', 'pannumber' => 'abcde 1234f',
            'gstnumber' => '27ABCDE1234F1Z5', 'tan_number' => 'ABCD12345E', 'pf_number' => 'MHBAN123', 'isdefault' => 1, 'tenant_id' => 1,
            'logo' => UploadedFile::fake()->createWithContent('logo.png', $png)], ['Accept' => 'application/json'])->assertOk()->assertJson(['status' => true]);
        $company = $this->made();
        $this->assertSame([(int) $this->tenant->id, false, true, 'ABCDE1234F', 'MHBAN123'],
            [(int) $company->tenant_id, $company->isdefault, $company->status, $company->getAttribute('pannumber'), $company->getAttribute('pf_number')]);
        $this->assertNotEmpty($company->logo);

        $this->postJson(route('group-company.update', $company->id), ['name' => 'PHPUnit Group Co', 'address' => 'Plot 2', 'state' => 'Karnataka'])->assertOk();
        $fresh = $company->fresh();
        $this->assertSame(['Plot 2', 'Karnataka', $company->logo], [$fresh?->getAttribute('address'), $fresh?->getAttribute('state'), $fresh?->logo]);
        $this->get(route('group-company.index'))->assertOk()->assertSee('PHPUnit Group Co')->assertSee('Karnataka');
    }

    public function test_wrong_values_are_refused(): void
    {
        $this->add(['address' => '', 'state' => 'Atlantis', 'gstnumber' => '123', 'pannumber' => 'X', 'tan_number' => 'X', 'pincode' => '12'])
            ->assertStatus(422)->assertJsonValidationErrors(['address', 'state', 'gstnumber', 'pannumber', 'tan_number', 'pincode']);
        $this->add(['name' => $this->tenant->company_name])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->add()->assertOk();
        $this->add()->assertStatus(422)->assertJsonValidationErrors('name');
    }

    public function test_of_the_main_company_only_the_numbers_change_and_it_stays_active(): void
    {
        $main = app(GroupCompanies::class)->main($this->tenant);
        $before = $main->name;
        $this->postJson(route('group-company.update', $main->id), ['name' => 'Hacked', 'esi_number' => '31000123450000999'])->assertOk();
        $this->assertSame([$before, '31000123450000999'], [$main->fresh()?->name, $main->fresh()?->getAttribute('esi_number')]);
        $this->postJson(route('group-company.status', $main->id), ['status' => 0])->assertStatus(422);
        $this->assertTrue($main->fresh()?->status);
    }

    public function test_a_company_with_active_employees_cannot_be_made_inactive(): void
    {
        $this->add()->assertOk();
        $company = $this->made();
        $person = User::where('role', 'employee')->where('status', 1)->whereHas('jobDetails')->firstOrFail();
        $counts = fn () => app(GroupCompanies::class)->list($this->tenant)->pluck('employees_count', 'id');
        $before = $counts();
        DB::table('user_job_details')->where('user_id', $person->id)->update(['company_id' => $company->id]);
        $this->assertSame(1, $counts()[$company->id]);
        $this->assertSame($before->sum(), $counts()->sum(), 'everyone is counted exactly once');

        $this->postJson(route('group-company.status', $company->id), ['status' => 0])->assertStatus(422)->assertJsonFragment(['message' => 'Move 1 active employee(s) to another company first.']);
        DB::table('user_job_details')->where('user_id', $person->id)->update(['company_id' => 999999999]); // unknown id = main company
        $this->assertSame($before->sum(), $counts()->sum());
        $this->postJson(route('group-company.status', $company->id), ['status' => 0])->assertOk();
        $this->assertFalse($company->fresh()?->status);
        $this->postJson(route('group-company.status', $company->id), ['status' => 1])->assertOk();
    }

    public function test_only_the_own_admin_with_the_feature(): void
    {
        $foreign = DB::table('companies')->where('tenant_id', '!=', $this->tenant->id)->value('id');
        $this->postJson(route('group-company.update', $foreign), ['name' => 'X', 'address' => 'X', 'state' => 'Delhi'])->assertNotFound();
        $this->postJson(route('group-company.status', $foreign), ['status' => 0])->assertNotFound();

        $this->get(route('department.index'))->assertSee(route('group-company.index'));
        $this->feature(false);
        $this->get(route('department.index'))->assertDontSee(route('group-company.index'));
        $this->getJson(route('group-company.index'))->assertForbidden();
        $this->feature(true);

        DB::table('users')->where('id', $this->admin->id)->update(['role' => 'hr']);
        app('auth')->forgetGuards();
        $this->actingAs(User::findOrFail($this->admin->id))->withSession(['tenant_id' => $this->tenant->id]);
        $this->get(route('group-company.index'))->assertOk()->assertDontSee('id="gcAdd"', false)->assertDontSee('js-gc-edit');
        $this->add()->assertForbidden();
        $this->postJson(route('group-company.status', app(GroupCompanies::class)->main($this->tenant)->id), ['status' => 1])->assertForbidden();
    }
}
