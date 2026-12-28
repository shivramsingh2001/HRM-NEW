<?php

namespace App\Services\Finance;

use App\Models\SalarySettlement;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read side of salary vouchers: list, lines with bank details. */
class SalaryVoucherQuery
{
    /** @param array<string, mixed> $filters search (voucher, reference, employee), from, to */
    public function paginate(int $tenantId, array $filters, int $perPage): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        return SalarySettlement::where('tenant_id', $tenantId)->with('settler:id,name')
            ->withCount(['items as reversed_count' => fn ($q) => $q->whereNotNull('reversed_at')])
            ->withSum(['items as reversed_amount' => fn ($q) => $q->whereNotNull('reversed_at')], 'amount')
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('payment_date', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('payment_date', '<=', $v))
            ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('voucher_number', 'like', "%{$search}%")
                ->orWhere('transaction_reference', 'like', "%{$search}%")
                ->orWhereHas('items', fn ($i) => $i->where('transaction_reference', 'like', "%{$search}%")
                    ->orWhereIn('user_id', User::where('tenant_id', $tenantId)->where('name', 'like', "%{$search}%")->select('id')))))
            ->orderByDesc('id')->paginate($perPage)->withQueryString();
    }

    /** @return Collection<int, \stdClass> */
    public function lines(SalarySettlement $settlement): Collection
    {
        $rows = DB::table('salary_settlement_items as i')
            ->leftJoin('users as u', 'u.id', '=', 'i.user_id')
            ->leftJoin('users as r', 'r.id', '=', 'i.reversed_by')
            ->where('i.tenant_id', $settlement->tenant_id)->where('i.salary_settlement_id', $settlement->id)
            ->orderBy('u.name')->orderBy('i.id')
            ->get(['i.*', 'u.name as employee_name', 'u.employee_id as employee_code', 'r.name as reversed_by_name']);
        $banks = $this->banks((int) $settlement->tenant_id, $rows->pluck('user_id')->all());

        return $rows->each(function ($row) use ($banks) {
            foreach (['account_number', 'ifsc', 'bank_name', 'branch_name'] as $column) {
                $row->{$column} = $banks[$row->user_id]->{$column} ?? null;
            }
        });
    }

    /**
     * @param  array<int, int>  $userIds
     * @return Collection<int, \stdClass> user id => bank row
     */
    public function banks(int $tenantId, array $userIds): Collection
    {
        return DB::table('user_bank_details')->where('tenant_id', $tenantId)->whereIn('user_id', $userIds)->whereNull('deleted_at')
            ->orderByDesc('id')->get(['user_id', 'account_number', 'ifsc', 'bank_name', 'branch_name'])->keyBy('user_id');
    }
}
