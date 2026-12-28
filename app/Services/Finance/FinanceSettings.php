<?php

namespace App\Services\Finance;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * A company's finance settings, kept in tenants.settings['finance']:
 *  - start_month (Y-m | null): salaries and expenses from this month go through
 *    Finance; earlier ones keep the old flow. Null = not started yet.
 *  - allow_same_person: the person who verified a record may also settle it
 *    (small companies). Off by default.
 */
class FinanceSettings
{
    /** @return array{start_month: ?string, allow_same_person: bool} */
    public function for(?Tenant $tenant): array
    {
        $saved = (array) ($tenant->settings['finance'] ?? []);

        return [
            'start_month' => $saved['start_month'] ?? null,
            'allow_same_person' => (bool) ($saved['allow_same_person'] ?? false),
        ];
    }

    public function save(int $tenantId, ?string $startMonth, bool $allowSamePerson): void
    {
        DB::transaction(function () use ($tenantId, $startMonth, $allowSamePerson) {
            // Locked: other settings live in the same JSON column.
            $tenant = Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $settings = $tenant->settings ?? [];
            $settings['finance'] = ['start_month' => $startMonth, 'allow_same_person' => $allowSamePerson];
            $tenant->forceFill(['settings' => $settings])->save(); // model save → audit log
        });
    }
}
