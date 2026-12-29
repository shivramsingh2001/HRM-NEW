<?php

namespace App\Services\User;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Employee page → "Assign Reportees" of a manager: who reports to them now and who
 * can be added. Saving is the ordinary bulk update (action reporting_head).
 */
class AssignableReportees
{
    public function __construct(private EmployeeBulkValues $values)
    {
    }

    /**
     * @return array{current: list<string>, options: list<array{user_id: int, name: string, employee_id: ?string, email: ?string, heads: ?string}>}
     */
    public function for(User $manager): array
    {
        $tenantId = (int) $manager->tenant_id;
        $people = User::mine()->where('tenant_id', $tenantId)->where('status', 1)->where('role', '!=', 'admin')
            ->where('id', '!=', $manager->id)->orderBy('name')->pluck('name', 'id');
        $reporting = $this->reporting($people->keys()->all(), (int) $manager->id);
        $blocked = [...$reporting, ...$this->above((int) $manager->id, $tenantId)];

        $options = [];
        foreach ($this->values->for('reporting_head', $people->keys()->diff($blocked)->map(fn ($id) => (int) $id)->values()->all(), $tenantId) as $row) {
            $options[] = ['user_id' => $row['user_id'], 'name' => $row['name'], 'employee_id' => $row['employee_id'], 'email' => $row['email'],
                'heads' => $row['current'] === 'Not set' ? null : $row['current']];
        }

        return ['current' => $people->only($reporting)->map(fn ($name) => (string) $name)->values()->all(), 'options' => $options];
    }

    /**
     * People who already have this manager as a head (older rows have only the single column).
     *
     * @param  array<int|string>  $userIds
     * @return list<int>
     */
    private function reporting(array $userIds, int $managerId): array
    {
        $several = DB::table('user_reporting_heads')->whereIn('user_id', $userIds)->where('reporting_head_id', $managerId)->pluck('user_id');
        $single = DB::table('user_job_details')->whereIn('user_id', $userIds)->where('reporting_head', $managerId)->pluck('user_id');

        return $several->merge($single)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * The manager's own heads, their heads and so on: they cannot also report to the manager.
     *
     * @return list<int>
     */
    private function above(int $managerId, int $tenantId): array
    {
        $found = [];
        for ($level = [$managerId]; $level !== [];) {
            $heads = DB::table('user_reporting_heads')->where('tenant_id', $tenantId)->whereIn('user_id', $level)->pluck('reporting_head_id')
                ->merge(DB::table('user_job_details')->where('tenant_id', $tenantId)->whereIn('user_id', $level)->whereNotNull('reporting_head')->pluck('reporting_head'))
                ->map(fn ($id) => (int) $id)->unique()->all();
            $level = array_values(array_diff($heads, $found, [$managerId]));
            $found = [...$found, ...$level];
        }

        return $found;
    }
}
