<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\User\EmployeeImportDetails;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Work type of a new employee is Field unless Office is chosen; an existing one keeps theirs. Rolled back. */
class DefaultWorkTypeTest extends TestCase
{
    private User $person;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::withoutGlobalScopes()->where('role', 'admin')->where('status', 1)
            ->whereIn('tenant_id', DB::table('users')->where('role', 'employee')->where('status', 1)->select('tenant_id'))->orderBy('tenant_id')->firstOrFail();
        app()->instance('current_tenant', Tenant::findOrFail($admin->tenant_id));
        DB::beginTransaction();
        $this->spy(AuditLogger::class);
        $this->actingAs($admin)->withSession(['tenant_id' => $admin->tenant_id]);
        $this->person = User::where('role', 'employee')->where('status', 1)->whereNotNull('employee_id')->orderBy('id')->firstOrFail();
        DB::table('user_job_details')->where('user_id', $this->person->id)->delete();
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function type(): ?string
    {
        return DB::table('user_job_details')->where('user_id', $this->person->id)->value('type');
    }

    /** @param array<string, string> $data */
    private function edit(array $data = []): void
    {
        $this->postJson(route('employee.update.step', encrypt($this->person->id)), $data + ['step' => 3, 'employment_type' => 'full-time'])->assertOk();
    }

    public function test_new_job_details_are_field_and_a_chosen_or_saved_office_stays(): void
    {
        $this->postJson(route('employee.save.step'), ['step' => 3, 'employee_id' => $this->person->employee_id, 'employment_type' => 'full-time'])->assertOk();
        $this->assertSame('field', $this->type());
        $this->edit(['type' => 'office']);
        $this->assertSame('office', $this->type());
        $this->edit(); // type not sent
        $this->assertSame('office', $this->type());
    }

    public function test_import_with_a_joining_date_gives_field(): void
    {
        $details = app(EmployeeImportDetails::class);
        [$values] = $details->check(['joining_date' => '15-08-2025'] + array_fill_keys(EmployeeImportDetails::FIELDS, ''), (int) $this->person->tenant_id);
        DB::table('user_bank_details')->where('user_id', $this->person->id)->delete();
        DB::table('user_basic_details')->where('user_id', $this->person->id)->delete();
        DB::table('user_locations')->where('user_id', $this->person->id)->delete();
        $details->save($this->person, $values);
        $this->assertSame('field', $this->type());
    }

    public function test_forms_preselect_field_only_for_a_new_employee(): void
    {
        $this->get(route('employee.index'))->assertOk()->assertSee('<option value="field" selected>Field</option>', false);
        $form = fn () => preg_replace('/\s+/', ' ', (string) $this->get(route('employee.profile.form', [encrypt($this->person->id), 'job']))->assertOk()->getContent());
        $this->assertStringContainsString('<option value="field" selected>Field</option>', $form());
        $this->edit(['type' => 'office']);
        $this->assertStringContainsString('<option value="office" selected>Office</option>', $form());
    }
}
