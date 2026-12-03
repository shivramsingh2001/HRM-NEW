<?php

namespace App\Services\Asset;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetHistory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Mobile "My Assets" (GET /api/my-assets, /api/my-assets/{id}; added 2026-12-03).
 * Same set of assets as the web My Assets page (AssetController::myAssets): every
 * asset the employee has ever had an assignment row for. Asset / AssetAssignment
 * are tenant-scoped via TenantTrait.
 *
 * `filter`: current = I hold it or must accept it, pending = waiting for my
 * acceptance, past = returned / transferred away. Accepting reuses
 * AssetLifecycleService::accept(), the same path as the web Accept button.
 */
class MyAssetService
{
    private const CURRENT = ['pending_acceptance', 'accepted'];

    private const PAST = ['returned', 'transferred'];

    /**
     * @param  array{filter?: ?string, status?: ?string, search?: ?string, per_page?: mixed}  $filters
     * @return LengthAwarePaginator<int, mixed>
     */
    public function paginate(User $me, array $filters): LengthAwarePaginator
    {
        $statuses = match ($filters['filter'] ?? null) {
            'current' => self::CURRENT,
            'pending' => ['pending_acceptance'],
            'past' => self::PAST,
            default => null,
        };

        $page = Asset::with(['category', 'type', 'branch', 'activeRepair'])
            ->whereHas('assignments', function ($q) use ($me, $statuses) {
                $q->where('user_id', $me->id);
                if ($statuses !== null) {
                    // judged on my latest assignment of the asset
                    $q->whereIn('status', $statuses)->whereRaw('asset_assignments.id = (select max(x.id) from asset_assignments x where x.asset_id = asset_assignments.asset_id and x.user_id = asset_assignments.user_id)');
                }
            })
            ->when(in_array($filters['status'] ?? null, Asset::STATUSES, true), fn ($q) => $q->where('status', $filters['status']))
            ->when($filters['search'] ?? null, function ($q, $s) {
                $like = '%'.$s.'%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('asset_code', 'like', $like)
                    ->orWhere('serial_number', 'like', $like)->orWhere('brand', 'like', $like));
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(min(100, (int) ($filters['per_page'] ?? 20) ?: 20));

        $latest = $this->latestAssignments($me, $page->getCollection()->pluck('id')->all());

        return $page->through(fn (Asset $a) => $this->row($a, $latest[$a->id] ?? null, $me));
    }

    /** Counts for the tabs / badge: {current, pending_acceptance, past, total}. */
    public function summary(User $me): array
    {
        $rows = AssetAssignment::query()
            ->where('user_id', $me->id)
            ->whereIn('id', fn ($q) => $q->selectRaw('max(id)')->from('asset_assignments')
                ->where('user_id', $me->id)->where('tenant_id', $me->tenant_id)->groupBy('asset_id'))
            ->pluck('status');

        return [
            'current' => $rows->filter(fn ($s) => in_array($s, self::CURRENT, true))->count(),
            'pending_acceptance' => $rows->filter(fn ($s) => $s === 'pending_acceptance')->count(),
            'past' => $rows->filter(fn ($s) => in_array($s, self::PAST, true))->count(),
            'total' => $rows->count(),
        ];
    }

    /** One asset with my assignment history and my part of its timeline; null when it is not mine. */
    public function show(User $me, int $assetId): ?array
    {
        $asset = Asset::with(['category', 'type', 'branch', 'activeRepair'])->find($assetId);
        if (! $asset) {
            return null;
        }

        $mine = AssetAssignment::with(['assignedBy:id,name', 'acceptedBy:id,name', 'returnedTo:id,name'])
            ->where('asset_id', $asset->id)
            ->where('user_id', $me->id)
            ->orderByDesc('id')
            ->get();
        if ($mine->isEmpty()) {
            return null;
        }

        $timeline = AssetHistory::query()
            ->where('asset_id', $asset->id)
            ->where('related_user_id', $me->id)
            ->with('actor:id,name')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (AssetHistory $h) => [
                'action' => $h->action,
                'action_label' => ucwords(strtolower(str_replace('_', ' ', (string) $h->action))),
                'status' => $h->status,
                'remarks' => $h->remarks,
                'by' => $h->actor?->name,
                'at' => $h->created_at?->toDateTimeString(),
                'at_formatted' => $h->created_at?->format('d M Y h:i A'),
            ])->values()->all();

        return $this->row($asset, $mine->first(), $me) + [
            'description' => $asset->description,
            'warranty_start_date' => $asset->warranty_start_date?->toDateString(),
            'assignments' => $mine->map(fn (AssetAssignment $as) => $this->assignment($as, (int) $asset->current_assignee_id === (int) $me->id))->values()->all(),
            'timeline' => $timeline,
        ];
    }

    /** One of my assignment rows (any status), or null. */
    public function myAssignment(User $me, int $assignmentId): ?AssetAssignment
    {
        return AssetAssignment::with('asset')
            ->where('id', $assignmentId)
            ->where('user_id', $me->id)
            ->first();
    }

    /**
     * @param  array<int, int>  $assetIds
     * @return array<int, AssetAssignment> asset_id => my latest assignment
     */
    private function latestAssignments(User $me, array $assetIds): array
    {
        if ($assetIds === []) {
            return [];
        }

        return AssetAssignment::with('assignedBy:id,name')
            ->where('user_id', $me->id)
            ->whereIn('asset_id', $assetIds)
            ->orderBy('id')
            ->get()
            ->keyBy('asset_id')   // ordered by id, so the last (newest) row per asset wins
            ->all();
    }

    /** @return array<string, mixed> */
    private function row(Asset $a, ?AssetAssignment $mine, User $me): array
    {
        $today = Carbon::today();
        $warranty = null;
        if ($a->warranty_end_date) {
            $end = $a->warranty_end_date;
            $warranty = $end->lt($today) ? 'expired' : ($end->lte($today->copy()->addDays(30)) ? 'expiring_soon' : 'active');
        }
        $holding = (int) $a->current_assignee_id === (int) $me->id;
        $repair = $holding ? $a->activeRepair : null;

        return [
            'id' => $a->id,
            'asset_code' => $a->asset_code,
            'name' => $a->name,
            'category' => $a->category?->name,
            'type' => $a->type?->name,
            'brand' => $a->brand,
            'model_number' => $a->model_number,
            'serial_number' => $a->serial_number,
            'status' => $a->status,
            'status_label' => ucwords(str_replace('_', ' ', (string) $a->status)),
            'condition' => $a->condition,
            'branch' => $a->branch?->name,
            'location_notes' => $a->location_notes,
            'image_url' => $a->image ? file_url($a->image, 'asset_attachment') : null,
            'is_with_me' => $holding,
            'my_assignment' => $mine ? $this->assignment($mine, $holding) : null,
            'warranty' => [
                'end_date' => $a->warranty_end_date?->toDateString(),
                'provider' => $a->warranty_provider,
                'status' => $warranty,
            ],
            'open_repair' => $repair ? [
                'status' => $repair->status,
                'issue' => $repair->issue_description,
                'reported_at' => $repair->reported_at,
                'expected_return_date' => $repair->expected_return_date,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function assignment(AssetAssignment $as, bool $assetWithMe): array
    {
        $fmt = fn ($d) => $d ? Carbon::parse($d)->format('d M Y h:i A') : null;

        return [
            'id' => $as->id,
            'status' => $as->status,
            'status_label' => ucwords(str_replace('_', ' ', (string) $as->status)),
            'can_accept' => $as->status === 'pending_acceptance',
            // same rule as the web My Assets "Return" button: accepted and the asset is with me
            'can_return' => $as->status === 'accepted' && $assetWithMe,
            'assigned_at' => $as->assigned_at?->toDateTimeString(),
            'assigned_at_formatted' => $fmt($as->assigned_at),
            'assigned_by' => $as->assignedBy?->name,
            'expected_return_date' => $as->expected_return_date?->toDateString(),
            'accepted_at' => $as->accepted_at?->toDateTimeString(),
            'accepted_at_formatted' => $fmt($as->accepted_at),
            'acknowledgement_note' => $as->acknowledgement_note,
            'returned_at' => $as->returned_at?->toDateTimeString(),
            'returned_at_formatted' => $fmt($as->returned_at),
            'return_condition' => $as->return_condition,
            'remarks' => $as->remarks,
        ];
    }
}
