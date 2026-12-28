<?php

namespace App\Services\Finance;

use App\Models\FinanceEvent;
use App\Models\FinanceReview;
use App\Models\Tenant;
use App\Models\User;

/**
 * What the salary and the expense gate share: from which month records go
 * through Finance, and every write to a review together with its history row.
 */
abstract class FinanceGate
{
    /** @var array<int, ?string> tenant id => start month, for one request */
    private array $startMonths = [];

    public function __construct(protected FinanceAccess $access, protected FinanceSettings $settings)
    {
    }

    /** FinanceReview::SALARY or FinanceReview::EXPENSE */
    abstract protected function subjectType(): string;

    /** First month (Y-m) whose records are paid by Finance; null when the module is off or not started. */
    public function startMonth(?int $tenantId): ?string
    {
        if (! $this->access->enabled($tenantId)) {
            return null;
        }
        if (! array_key_exists($tenantId, $this->startMonths)) {
            $this->startMonths[$tenantId] = $this->settings->for(Tenant::find($tenantId))['start_month'];
        }

        return $this->startMonths[$tenantId];
    }

    /** @param array<string, mixed> $extra other columns to set with the move */
    public function move(FinanceReview $review, string $status, string $action, ?User $actor, ?string $note = null, array $extra = []): void
    {
        $from = $review->status;
        $review->update(['status' => $status] + $extra);
        $this->log($review, $action, $from, $status, $actor, $note);
    }

    public function log(FinanceReview $review, string $action, ?string $from, ?string $to, ?User $actor, ?string $note = null): void
    {
        FinanceEvent::create([
            'tenant_id' => $review->tenant_id, 'finance_review_id' => $review->id, 'action' => $action,
            'from_status' => $from, 'to_status' => $to, 'note' => $note === null ? null : mb_substr($note, 0, 500), 'actor_id' => $actor?->id,
        ]);
    }

    protected function reviewOf(int $subjectId): ?FinanceReview
    {
        return FinanceReview::where('subject_type', $this->subjectType())->where('subject_id', $subjectId)->lockForUpdate()->first();
    }

    /**
     * Start (or restart, after it came back) the check of a record. An open review is left as it is.
     *
     * @param  array{user_id: int, period: string, amount: mixed}  $snapshot
     */
    protected function openReview(int $tenantId, int $subjectId, array $snapshot, ?User $actor): FinanceReview
    {
        $fresh = $snapshot + ['status' => FinanceReview::IN_REVIEW] + FinanceReview::UNVERIFIED;
        $review = FinanceReview::createOrFirst(
            ['subject_type' => $this->subjectType(), 'subject_id' => $subjectId],
            $fresh + ['tenant_id' => $tenantId]
        );
        if ($review->wasRecentlyCreated) {
            $this->log($review, 'received', null, FinanceReview::IN_REVIEW, $actor);
        } elseif (! in_array($review->status, FinanceReview::OPEN, true)) {
            $this->move($review, FinanceReview::IN_REVIEW, 'received_again', $actor, null, $fresh); // same person keeps the assignment
        }

        return $review;
    }

    /** The record left Finance (taken back, cancelled, withdrawn). */
    protected function returnReview(int $subjectId, ?User $actor, ?string $note): void
    {
        $review = $this->reviewOf($subjectId);
        if ($review && $review->status !== FinanceReview::RETURNED) {
            $this->move($review, FinanceReview::RETURNED, 'returned', $actor, $note, FinanceReview::UNVERIFIED);
        }
    }
}
