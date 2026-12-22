<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\User\EmployeeIdService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Manual employee IDs — Phase 1: the format rules, unique per company (case-insensitive),
 * collision-safe auto IDs, and the Basic Setup "ID entry" setting. Phase 2: the Employee ID
 * field on Add Employee (wizard step 1) and the live check. Every row written here is
 * removed in tearDown (dev DB).
 */
class EmployeeIdManualModeTest extends TestCase
{
    private User $admin;

    private int $otherTenant;

    /** @var array<int, int> */
    private array $createdUsers = [];

    private ?string $originalMode;

    private ?string $originalPrefix;

    private \Carbon\Carbon $startedAt;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasColumn('tenants', 'employee_id_mode')) {
            $this->markTestSkipped('2026_12_16_000001_employee_id_manual_mode not migrated on this DB.');
        }
        $this->admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)->whereNotNull('tenant_id')->orderBy('id')->firstOrFail();
        $this->otherTenant = (int) DB::table('tenants')->where('id', '!=', $this->admin->tenant_id)->orderBy('id')->value('id');
        $this->originalMode = DB::table('tenants')->where('id', $this->admin->tenant_id)->value('employee_id_mode');
        $this->originalPrefix = DB::table('tenants')->where('id', $this->admin->tenant_id)->value('employee_id_prefix');
        $this->startedAt = now()->subSecond();
    }

    protected function tearDown(): void
    {
        // employees made through the Add Employee wizard in the phase 2 tests
        $wizard = DB::table('users')->where('email', 'like', 'eidwiz%@example.test')->pluck('id')->all();
        if ($wizard) {
            DB::table('audit_logs')->where('entity_type', 'users')->whereIn('entity_id', $wizard)->delete();
            DB::table('users')->whereIn('id', $wizard)->delete();
        }
        DB::table('users')->whereIn('id', $this->createdUsers)->delete();
        DB::table('tenants')->where('id', $this->admin->tenant_id)
            ->update(['employee_id_mode' => $this->originalMode ?? 'auto', 'employee_id_prefix' => $this->originalPrefix]);
        DB::table('audit_logs')->where('entity_type', 'tenants')->where('entity_id', $this->admin->tenant_id)
            ->where('created_at', '>=', $this->startedAt)->where('new_values', 'like', '%employee_id_mode%')->delete();
        parent::tearDown();
    }

    private function makeUser(int $tenantId, ?string $employeeId): int
    {
        $tag = uniqid('eid', true);
        $id = (int) DB::table('users')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'EID Test ' . $tag,
            'email' => $tag . '@example.test',
            'contact' => (string) random_int(6000000000, 6999999999),
            'password' => bcrypt('secret12'),
            'role' => 'employee',
            'status' => 1,
            'employee_id' => $employeeId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdUsers[] = $id;

        return $id;
    }

    public function test_format_rules(): void
    {
        foreach (['1045', 'KR-045', 'abc_1/2', 'A', str_repeat('9', 20)] as $ok) {
            $this->assertNull(EmployeeIdService::formatError($ok), "{$ok} should be allowed");
        }
        foreach (['', ' ', '-12', 'AB 12', 'AB#1', str_repeat('9', 21), 'ä12'] as $bad) {
            $this->assertNotNull(EmployeeIdService::formatError($bad), "{$bad} should be refused");
        }
        $this->assertNull(EmployeeIdService::formatError('  KR-045  '), 'surrounding spaces are trimmed');
    }

    public function test_two_companies_can_use_the_same_id(): void
    {
        $this->makeUser($this->admin->tenant_id, 'ZZT-1045');
        $this->makeUser($this->otherTenant, 'ZZT-1045');

        $this->assertSame(2, DB::table('users')->where('employee_id', 'ZZT-1045')->count());
    }

    public function test_same_company_duplicate_is_refused_case_insensitively(): void
    {
        $holder = $this->makeUser($this->admin->tenant_id, 'ZZT-2001');
        $tenant = $this->admin->tenant_id;

        $this->assertFalse(EmployeeIdService::isAvailable($tenant, 'zzt-2001'));
        $this->assertTrue(EmployeeIdService::isAvailable($tenant, 'ZZT-2001', $holder), 'the holder itself may keep it');
        $this->assertTrue(EmployeeIdService::isAvailable($this->otherTenant, 'ZZT-2001'));
        $this->assertStringContainsString('already used by EID Test', (string) EmployeeIdService::problem($tenant, 'Zzt-2001'));

        // the database refuses it too (users_tenant_employee_id_unique)
        $this->expectException(QueryException::class);
        $this->makeUser($tenant, 'zzt-2001');
    }

    public function test_rules_for_a_form_field(): void
    {
        $this->makeUser($this->admin->tenant_id, 'ZZT-3001');
        $rules = ['employee_id' => EmployeeIdService::rules($this->admin->tenant_id, null, true)];

        $this->assertTrue(validator(['employee_id' => 'ZZT-3002'], $rules)->passes());
        $this->assertFalse(validator(['employee_id' => 'ZZT-3001'], $rules)->passes());
        $this->assertFalse(validator(['employee_id' => 'bad id'], $rules)->passes());
        $this->assertFalse(validator(['employee_id' => ''], $rules)->passes(), 'required in manual mode');
        $optional = ['employee_id' => EmployeeIdService::rules($this->admin->tenant_id)];
        $this->assertTrue(validator(['employee_id' => ''], $optional)->passes(), 'blank = auto-generate');
    }

    public function test_auto_id_never_collides_with_a_typed_one(): void
    {
        $tenant = $this->admin->tenant_id;
        DB::table('tenants')->where('id', $tenant)->update(['employee_id_prefix' => 'ZQ']);
        $user = $this->makeUser($tenant, null);
        $auto = 'ZQ' . str_pad((string) $user, (int) config('employee_id.padding_length', 6), '0', STR_PAD_LEFT);

        $this->assertSame($auto, EmployeeIdService::generate($tenant, $user));

        // someone else typed exactly that ID → the auto one gets "-1", then "-2"
        $this->makeUser($tenant, $auto);
        $this->assertSame($auto . '-1', EmployeeIdService::generate($tenant, $user));
        $this->makeUser($tenant, $auto . '-1');
        $this->assertSame($auto . '-2', EmployeeIdService::generate($tenant, $user));
    }

    public function test_mode_defaults_to_auto_and_settings_save_it(): void
    {
        $tenant = $this->admin->tenant_id;
        DB::table('tenants')->where('id', $tenant)->update(['employee_id_mode' => 'auto']);
        $this->assertSame('auto', EmployeeIdService::modeFor($tenant));

        $this->actingAs($this->admin)->withSession(['tenant_id' => $tenant])
            ->put(route('employee-id-settings.update'), ['employee_id_prefix' => 'zq', 'employee_id_mode' => 'manual'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertTrue(EmployeeIdService::isManual($tenant));
        $this->assertSame('ZQ', DB::table('tenants')->where('id', $tenant)->value('employee_id_prefix'));
        $this->assertTrue(DB::table('audit_logs')->where('entity_type', 'tenants')->where('entity_id', $tenant)
            ->where('created_at', '>=', $this->startedAt)->where('new_values', 'like', '%employee_id_mode%')->exists(),
            'the mode change is in the audit log');

        $this->actingAs($this->admin)->withSession(['tenant_id' => $tenant])
            ->put(route('employee-id-settings.update'), ['employee_id_prefix' => 'ZQ', 'employee_id_mode' => 'sometimes'])
            ->assertSessionHasErrors('employee_id_mode');
    }

    public function test_settings_page_shows_the_id_entry_choice(): void
    {
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->admin->tenant_id])
            ->get(route('workforce-settings.index'))
            ->assertOk()->assertSee('Employee ID Format')->assertSee('ID entry')
            ->assertSee('name="employee_id_mode"', false)->assertSee('Enter manually');
    }

    // ------------------------------------------------------------- phase 2: Add Employee wizard

    /** POST wizard step 1 as the admin; $draft = this wizard's draft employee_id (Previous → Next re-save). */
    private function step1(array $o = [], ?string $draft = null, ?string $tag = null)
    {
        $tag ??= uniqid();

        return $this->actingAs($this->admin)
            ->withSession(['tenant_id' => $this->admin->tenant_id] + ($draft ? ['employee_id' => $draft] : []))
            ->postJson(route('employee.save.step'), $o + [
                'step' => 1, 'employee_id' => $draft,
                'name' => 'EID Wizard ' . $tag, 'email' => 'eidwiz' . $tag . '@example.test',
                'contact' => (string) random_int(6000000000, 6999999999),
                'password' => 'secret12', 'password_confirmation' => 'secret12', 'role' => 'employee',
            ]);
    }

    private function setMode(string $mode): void
    {
        DB::table('tenants')->where('id', $this->admin->tenant_id)->update(['employee_id_mode' => $mode]);
    }

    public function test_wizard_auto_mode_blank_gets_an_auto_id_and_a_typed_one_is_kept(): void
    {
        $this->setMode('auto');
        $auto = $this->step1()->assertOk()->json();
        $this->assertStringStartsWith(EmployeeIdService::prefixFor($this->admin->tenant_id), $auto['employee_id']);

        $typed = 'Zq-' . random_int(10000, 99999);
        $res = $this->step1(['custom_employee_id' => ' ' . $typed . ' '])->assertOk()->json();
        $this->assertSame($typed, $res['employee_id'], 'trimmed, case kept');
        $this->assertSame($typed, DB::table('users')->where('id', $res['user_id'])->value('employee_id'));
    }

    public function test_wizard_manual_mode_needs_an_id_and_refuses_a_taken_or_bad_one(): void
    {
        $this->setMode('manual');
        $this->step1()->assertStatus(422)->assertJsonValidationErrors('custom_employee_id');
        $this->step1(['custom_employee_id' => 'AB 12'])->assertStatus(422)->assertJsonValidationErrors('custom_employee_id');

        $taken = 'ZQT-' . random_int(10000, 99999);
        $this->makeUser($this->admin->tenant_id, $taken);
        $msg = $this->step1(['custom_employee_id' => strtolower($taken)])->assertStatus(422)->json('errors.custom_employee_id.0');
        $this->assertStringContainsString('already used by', $msg);

        // the same ID in another company is fine
        $foreign = 'ZQO-' . random_int(10000, 99999);
        $this->makeUser($this->otherTenant, $foreign);
        $this->step1(['custom_employee_id' => $foreign])->assertOk();
    }

    public function test_wizard_previous_then_next_updates_the_same_draft(): void
    {
        $this->setMode('manual');
        $tag = uniqid();
        $first = 'ZQD-' . random_int(10000, 99999);
        $one = $this->step1(['custom_employee_id' => $first], null, $tag)->assertOk()->json();

        // back to step 1 and the ID changed: same draft employee, new ID, no second employee
        $second = $first . 'X';
        $two = $this->step1(['custom_employee_id' => $second], $first, $tag)->assertOk()->json();
        $this->assertSame($one['user_id'], $two['user_id']);
        $this->assertSame($second, DB::table('users')->where('id', $one['user_id'])->value('employee_id'));
        $this->assertSame(1, DB::table('users')->where('email', 'eidwiz' . $tag . '@example.test')->count());

        // re-sending its own ID is not "already used"
        $this->step1(['custom_employee_id' => $second], $second, $tag)->assertOk();
    }

    public function test_wizard_never_overwrites_another_employee(): void
    {
        $this->setMode('auto');
        $other = $this->makeUser($this->admin->tenant_id, 'ZQN-' . random_int(10000, 99999));
        $otherCode = (string) DB::table('users')->where('id', $other)->value('employee_id');

        // the page sends someone else's employee_id that is not this wizard's draft
        $res = $this->actingAs($this->admin)->withSession(['tenant_id' => $this->admin->tenant_id])
            ->postJson(route('employee.save.step'), [
                'step' => 1, 'employee_id' => $otherCode, 'name' => 'EID Wizard x', 'email' => 'eidwiz' . uniqid() . '@example.test',
                'contact' => (string) random_int(6000000000, 6999999999), 'password' => 'secret12',
                'password_confirmation' => 'secret12', 'role' => 'employee',
            ])->assertOk()->json();
        $this->assertNotSame($other, $res['user_id']);
        $this->assertStringStartsWith('EID Test', (string) DB::table('users')->where('id', $other)->value('name'));
    }

    public function test_live_check_endpoint(): void
    {
        $taken = 'ZQC-' . random_int(10000, 99999);
        $holder = $this->makeUser($this->admin->tenant_id, $taken);
        $get = fn (array $q) => $this->actingAs($this->admin)->withSession(['tenant_id' => $this->admin->tenant_id])
            ->getJson(route('employee.id-check', $q))->assertOk()->json();

        $this->assertTrue($get(['id' => 'ZQ-FREE-' . random_int(1000, 9999)])['ok']);
        $this->assertFalse($get(['id' => strtolower($taken)])['ok']);
        $this->assertTrue($get(['id' => $taken, 'ignore' => $holder])['ok'], 'own ID is free for its holder');
        $this->assertSame(EmployeeIdService::FORMAT_MESSAGE, $get(['id' => '#bad'])['message']);

        $employee = User::withoutGlobalScopes()->where('tenant_id', $this->admin->tenant_id)->where('role', 'employee')->where('status', 1)->first();
        if ($employee) {
            $res = $this->actingAs($employee)->withSession(['tenant_id' => $this->admin->tenant_id])
                ->get(route('employee.id-check', ['id' => $taken]));
            $this->assertNotSame(200, $res->status(), 'employees cannot use the check');
        }
    }

    public function test_add_forms_show_the_employee_id_field(): void
    {
        $page = fn (string $route) => $this->actingAs($this->admin)->withSession(['tenant_id' => $this->admin->tenant_id])->get(route($route));

        $this->setMode('manual');
        $page('employee.create')->assertOk()->assertSee('name="custom_employee_id"', false)
            ->assertSee('data-required="1"', false)->assertSee('EmployeeIdField.bind', false);
        $page('employee.index')->assertOk()->assertSee('id="employeeIdFieldWrapper"', false)
            ->assertSee('EmployeeIdField.bind', false);

        $this->setMode('auto');
        $page('employee.create')->assertOk()->assertSee('Leave blank to create one automatically');
    }
}
