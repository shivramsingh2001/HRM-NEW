<?php

namespace App\Services\Payroll;

use App\Models\MonthlyPayroll;
use Illuminate\Support\Facades\DB;

/**
 * Bank details + company row printed on a payslip (show page and PDFs). Was
 * the same raw `SELECT * … LIMIT 1` copied five times in
 * MonthlyPayrollController; same rows, now one query-builder implementation.
 */
class PayslipContext
{
    public function bankDetails(int $userId, ?int $tenantId): ?object
    {
        return $tenantId === null ? null : DB::table('user_bank_details')
            ->where('user_id', $userId)
            ->where('tenant_id', $tenantId)
            ->first();
    }

    /**
     * Company printed on a payslip: the `tenants` row, or, when the payslip has its own
     * company stored (Group Companies), the same row with those details and `numbers`
     * (label => registration number) on it.
     */
    public function company(?int $tenantId, ?MonthlyPayroll $payslip = null): ?object
    {
        $company = $tenantId === null ? null : DB::table('tenants')->where('id', $tenantId)->first();
        $stored = $payslip?->company_details;
        if (! $company || ! $stored) {
            return $company;
        }
        $get = fn (string $key) => trim((string) ($stored[$key] ?? ''));
        $main = (bool) ($stored['main'] ?? false);

        // The tenant's own old logo may have been deleted when it was replaced.
        if (! $main || ($get('logo') !== (string) $company->logo && file_storage()->exists($get('logo'), 'tenant_logo'))) {
            $company->logo = $get('logo');
        }
        $company->is_group_company = ! $main;
        $company->company_name = $main ? $get('name') : ($get('legal_name') ?: $get('name'));
        $company->address = $main ? ($get('address') ?: null) : $this->fullAddress($get);
        $company->state = $get('state');
        $company->gst_number = $get('gstnumber');
        $company->pan_number = $get('pannumber');
        $company->numbers = array_filter([
            'PF' => $get('pf_number'), 'ESI' => $get('esi_number'), 'PT' => $get('pt_number'),
            'TAN' => $get('tan_number'), 'LIN' => $get('lin_number'),
        ]);

        return $company;
    }

    /** Street, city, state - PIN code; a part already written in the street is not repeated. */
    private function fullAddress(\Closure $get): string
    {
        $address = $get('address');
        foreach (['city', 'state'] as $part) {
            if ($get($part) !== '' && stripos($address, $get($part)) === false) {
                $address .= ', '.$get($part);
            }
        }

        return $get('pincode') !== '' && ! str_contains($address, $get('pincode')) ? $address.' - '.$get('pincode') : $address;
    }
}
