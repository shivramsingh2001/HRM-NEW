<?php

namespace Tests\Feature;

use App\Models\MonthlyPayroll;
use App\Models\PayrollAuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Payroll\SalaryPaymentException;
use App\Services\Payroll\SalaryPaymentService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Finance module plan, Phase 1 — safe salary payment: no second payment, paid
 * only changes through reopen + reason, payment details required, every change
 * logged. Dev DB, everything rolled back.
 */
class SalaryPaymentStatusTest extends TestCase
{
    private const PAY = ['payment_status' => 'paid', 'payment_date' => '2031-03-31', 'payment_mode' => 'Bank Transfer', 'transaction_reference' => 'UTR-100'];

    private User $admin;

    private int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\EnsureFeatureEnabled::class]);
        $this->tenantId = (int) DB::table('users')->where('status', 1)->whereNotNull('tenant_id')
            ->whereIn('tenant_id', DB::table('users')->where('role', 'admin')->where('status', 1)->select('tenant_id'))
            ->where('role', 'employee')->groupBy('tenant_id')->havingRaw('COUNT(*) >= 3')->orderBy('tenant_id')->value('tenant_id');
        $this->admin = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'admin')->where('status', 1)->firstOrFail();
        app()->instance('current_tenant', Tenant::find($this->tenantId));
        DB::beginTransaction();
        $this->actingAs($this->admin)->withSession(['tenant_id' => $this->tenantId]);
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function slip(int $n = 0, array $extra = []): MonthlyPayroll
    {
        $user = User::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->where('role', 'employee')->where('status', 1)->orderBy('id')->skip($n)->firstOrFail();
        $id = DB::table('monthly_payrolls')->insertGetId($extra + [
            'tenant_id' => $this->tenantId, 'user_id' => $user->id, 'payroll_month' => '2031-03', 'processing_date' => '2031-03-31',
            'total_working_days' => 26, 'gross_earnings' => 50000, 'total_deductions' => 5000, 'net_payable' => 45000,
            'payment_status' => 'pending', 'processed_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return MonthlyPayroll::findOrFail($id);
    }

    private function logs(MonthlyPayroll $slip, string $action)
    {
        return PayrollAuditLog::where('auditable_type', MonthlyPayroll::class)->where('auditable_id', $slip->id)->where('action', $action)->get();
    }

    public function test_paid_needs_date_mode_and_a_reference_unless_cash(): void
    {
        $slip = $this->slip();
        $url = route('monthly-payrolls.status', $slip->id);

        foreach (['payment_date', 'payment_mode', 'transaction_reference'] as $missing) {
            $this->patch($url, array_diff_key(self::PAY, [$missing => 1]))->assertSessionHasErrors($missing)->assertSessionHas('error');
            $this->post(route('monthly-payrolls.bulk-update'), array_diff_key(self::PAY, [$missing => 1]) + ['ids' => [$slip->id]])->assertSessionHasErrors($missing);
        }
        $this->patch($url, ['payment_mode' => 'Barter'] + self::PAY)->assertSessionHasErrors('payment_mode');
        $this->assertSame('pending', $slip->fresh()->payment_status);

        $this->patch($url, ['payment_status' => 'paid', 'payment_date' => '2031-03-31', 'payment_mode' => 'Cash'])->assertSessionHas('success');
        $this->assertSame('paid', $slip->fresh()->payment_status);
        $this->assertFalse($slip->fresh()->isPaidWithoutReference(), 'cash needs no reference');
    }

    public function test_a_paid_payslip_is_never_paid_twice_or_moved_without_reopen(): void
    {
        $slip = $this->slip();
        $this->patch(route('monthly-payrolls.status', $slip->id), self::PAY)->assertSessionHas('success');

        foreach (['pending', 'processed', 'cancelled'] as $status) {
            $this->patch(route('monthly-payrolls.status', $slip->id), ['payment_status' => $status])->assertSessionHas('error');
        }
        $this->patch(route('monthly-payrolls.status', $slip->id), ['transaction_reference' => 'UTR-200'] + self::PAY)->assertSessionHas('error');
        $this->post(route('monthly-payrolls.bulk-update'), ['ids' => [$slip->id], 'payment_status' => 'pending'])->assertSessionHas('error');

        $slip->refresh();
        $this->assertSame(['paid', 'UTR-100'], [$slip->payment_status, $slip->transaction_reference]);
    }

    public function test_bulk_paid_saves_the_details_logs_each_and_skips_paid_and_cancelled(): void
    {
        $a = $this->slip(0);
        $paid = $this->slip(1, ['payment_status' => 'paid', 'payment_date' => '2031-03-01', 'transaction_reference' => 'OLD']);
        $cancelled = $this->slip(2, ['payment_status' => 'cancelled']);

        $this->post(route('monthly-payrolls.bulk-update'), ['ids' => [$a->id, $paid->id, $cancelled->id]] + self::PAY)
            ->assertSessionHas('success')->assertSessionHas('warning');

        $a->refresh();
        $this->assertSame(['paid', '2031-03-31', 'Bank Transfer', 'UTR-100'],
            [$a->payment_status, $a->payment_date->toDateString(), $a->payment_mode, $a->transaction_reference]);
        $this->assertSame('OLD', $paid->fresh()->transaction_reference);
        $this->assertSame('cancelled', $cancelled->fresh()->payment_status);

        $log = $this->logs($a, 'updated')->last();
        $this->assertSame((int) $this->admin->id, (int) $log->actor_id);
        $this->assertSame(['pending', 'paid'], [$log->old_values['payment_status'], $log->new_values['payment_status']]);
        $this->assertCount(0, $this->logs($paid, 'updated'));
    }

    public function test_reopen_keeps_the_old_payment_in_the_log_and_it_can_be_paid_again(): void
    {
        $slip = $this->slip();
        $this->patch(route('monthly-payrolls.status', $slip->id), self::PAY);
        $this->post(route('monthly-payrolls.reopen', $slip->id), ['reason' => 'Wrong HRA'])->assertRedirect(route('monthly-payrolls.edit', $slip->id));

        $slip->refresh();
        $this->assertSame(['pending', null, null], [$slip->payment_status, $slip->payment_date, $slip->transaction_reference]);
        $log = $this->logs($slip, 'reopened')->first();
        $this->assertSame(['paid', '2031-03-31', 'UTR-100'], [$log->old_values['payment_status'], $log->old_values['payment_date'], $log->old_values['transaction_reference']]);
        $this->assertSame('Wrong HRA', $log->new_values['reason']);

        $this->patch(route('monthly-payrolls.status', $slip->id), ['transaction_reference' => 'UTR-101'] + self::PAY)->assertSessionHas('success');
        $this->assertSame('UTR-101', $slip->fresh()->transaction_reference);
    }

    public function test_the_service_rechecks_the_stored_row_not_the_copy_it_was_given(): void
    {
        $stale = $this->slip();
        DB::table('monthly_payrolls')->where('id', $stale->id)->update(['payment_status' => 'paid']);
        $result = app(SalaryPaymentService::class)->changeStatus([$stale->id], 'paid', self::PAY, null, $this->admin);
        $this->assertCount(0, $result['changed']);
        $this->assertCount(1, $result['skipped']);

        DB::table('monthly_payrolls')->where('id', $stale->id)->update(['payment_status' => 'pending']);
        $stale->payment_status = 'paid';
        $this->expectException(SalaryPaymentException::class);
        app(SalaryPaymentService::class)->reopen($stale, 'already reopened elsewhere', $this->admin);
    }

    public function test_another_companys_payslip_is_not_touched(): void
    {
        $slip = $this->slip();
        $other = (int) DB::table('tenants')->where('id', '!=', $this->tenantId)->value('id');
        DB::table('monthly_payrolls')->where('id', $slip->id)->update(['tenant_id' => $other]);

        $this->post(route('monthly-payrolls.bulk-update'), ['ids' => [$slip->id]] + self::PAY)->assertSessionHas('error');
        $this->patch(route('monthly-payrolls.status', $slip->id), self::PAY)->assertSessionHas('error');
        $this->assertSame('pending', DB::table('monthly_payrolls')->where('id', $slip->id)->value('payment_status'));
    }

    public function test_pages_show_the_payment_fields_and_mark_old_payments_without_a_reference(): void
    {
        $old = $this->slip(0, ['payment_status' => 'paid', 'payment_date' => '2031-03-01', 'payment_mode' => 'Bank Transfer']);

        $this->get(route('monthly-payrolls.index', ['month' => '2031-03']))->assertOk()
            ->assertSee('bulkPaidModal')->assertSee('No reference')->assertSee('salary-payment-fields.js');
        $this->get(route('monthly-payrolls.show', $old->id))->assertOk()->assertSee('No reference recorded');
    }
}
