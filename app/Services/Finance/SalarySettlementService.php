<?php

namespace App\Services\Finance;

use App\Models\FinanceReview;
use App\Models\MonthlyPayroll;
use App\Models\SalarySettlement;
use App\Models\SalarySettlementItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Payroll\SalaryPaymentException;
use App\Services\Payroll\SalaryPaymentService;
use App\Services\Storage\FileStorageService;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Pays verified salaries and reverses payments. One voucher per payment run,
 * all-or-nothing: if any selected salary cannot be paid, none is.
 */
class SalarySettlementService
{
    /** Two form fields per line; PHP drops fields after max_input_vars (default 1000), so stay well below it. */
    public const MAX_LINES = 400;

    public function __construct(
        private FinanceAccess $access,
        private FinanceSettings $settings,
        private SalaryReviewService $reviews,
        private SalaryFinanceGate $gate,
        private SalaryPaymentService $payments,
        private FileStorageService $files,
    ) {
    }

    /**
     * @param  array<int|string, ?string>  $lines  finance review id => that employee's own reference (optional)
     * @param  array{payment_date: string, payment_mode: string, transaction_reference?: ?string, remarks?: ?string}  $payment
     * @return array{settlement: SalarySettlement, duplicate: bool}
     *
     * @throws FinanceException
     */
    public function settle(User $actor, array $lines, array $payment, string $idempotencyKey, ?UploadedFile $proof = null): array
    {
        if (! $this->access->can($actor, 'settle') || ! $this->access->can($actor, 'view_salary')) {
            throw new FinanceException('You do not have access to pay salaries.');
        }
        $tenantId = (int) $actor->tenant_id;
        if ($existing = $this->byKey($tenantId, $idempotencyKey)) {
            return ['settlement' => $existing, 'duplicate' => true];
        }

        $stored = $proof ? $this->files->upload($proof, 'finance_proof', ['tenant' => $tenantId]) : null;
        try {
            $settlement = DB::transaction(fn () => $this->post($actor, $tenantId, $lines, $payment, $idempotencyKey, $stored?->path, $stored?->originalName));
        } catch (\Throwable $e) {
            // A reimbursement on one of the payslips can no longer be paid, or a payslip moved meanwhile.
            if ($e instanceof \App\Exceptions\ExpenseException || $e instanceof SalaryPaymentException) {
                $e = new FinanceException('Nothing was paid: '.$e->getMessage(), 0, $e);
            }
            if ($stored) {
                $this->files->delete($stored->path, 'finance_proof');
            }
            // The same form sent twice at once: the second insert loses on the unique key.
            if ($e instanceof \Illuminate\Database\UniqueConstraintViolationException && ($existing = $this->byKey($tenantId, $idempotencyKey))) {
                return ['settlement' => $existing, 'duplicate' => true];
            }

            throw $e;
        }

        return ['settlement' => $settlement, 'duplicate' => false];
    }

    /**
     * Take back payments made in error. The voucher line stays, marked as
     * reversed; the salary goes back to Finance Review.
     *
     * @param  array<int, int|string>|null  $itemIds  null = every line still standing
     * @return int lines reversed
     *
     * @throws FinanceException
     */
    public function reverse(User $actor, SalarySettlement $settlement, ?array $itemIds, string $reason): int
    {
        if (! $this->access->can($actor, 'reverse')) {
            throw new FinanceException('Only a Finance Manager or an admin can reverse a payment.');
        }

        return DB::transaction(function () use ($actor, $settlement, $itemIds, $reason) {
            $standing = fn () => SalarySettlementItem::where('salary_settlement_id', $settlement->id)->whereNotNull('active_payroll_id')
                ->when($itemIds !== null, fn ($q) => $q->whereIn('id', $itemIds));
            $this->reviews->lockSubjects($standing()->pluck('monthly_payroll_id')->all()); // payslips first, as HR's reopen does
            $items = $standing()->orderBy('id')->lockForUpdate()->get();
            if ($items->isEmpty()) {
                throw new FinanceException('Nothing to reverse: these payments are already reversed.');
            }

            foreach ($items as $item) {
                if ((int) $item->user_id === (int) $actor->id) {
                    throw new FinanceException('Nothing was reversed: one of these is '.$this->reviews->own().'.');
                }
                $slip = MonthlyPayroll::whereKey($item->monthly_payroll_id)->firstOrFail();
                try {
                    $this->payments->reverseByFinance($slip, $settlement->voucher_number, $reason, $actor);
                } catch (SalaryPaymentException|\App\Exceptions\ExpenseException $e) {
                    throw new FinanceException('Nothing was reversed: '.$e->getMessage());
                }
                $item->update(['active_payroll_id' => null, 'reversed_by' => $actor->id, 'reversed_at' => now(), 'reversal_reason' => $reason]);

                $review = FinanceReview::whereKey($item->finance_review_id)->lockForUpdate()->firstOrFail();
                $this->gate->move($review, FinanceReview::IN_REVIEW, 'reversed', $actor, $settlement->voucher_number.': '.$reason,
                    FinanceReview::UNVERIFIED);
            }

            return $items->count();
        });
    }

    private function byKey(int $tenantId, string $key): ?SalarySettlement
    {
        return SalarySettlement::where('tenant_id', $tenantId)->where('idempotency_key', $key)->first();
    }

    /**
     * @param  array<int|string, ?string>  $lines
     * @param  array<string, mixed>  $payment
     */
    private function post(User $actor, int $tenantId, array $lines, array $payment, string $key, ?string $proofPath, ?string $proofName): SalarySettlement
    {
        $this->reviews->lockSubjects($this->reviews->visibleTo($actor)->whereIn('finance_reviews.id', array_keys($lines))->pluck('finance_reviews.subject_id')->all());
        $reviews = $this->reviews->visibleTo($actor)->whereIn('finance_reviews.id', array_keys($lines))
            ->orderBy('finance_reviews.id')->lockForUpdate()->get();
        if ($reviews->isEmpty() || $reviews->count() !== count($lines)) {
            throw new FinanceException('Some of the selected salaries are not available any more. Refresh the page and select again.');
        }

        $samePerson = $this->settings->for(Tenant::find($tenantId))['allow_same_person'];
        $names = User::whereIn('id', $reviews->pluck('user_id'))->pluck('name', 'id');
        $needsReference = ! in_array($payment['payment_mode'], SalaryPaymentService::MODES_WITHOUT_REFERENCE, true);
        $problems = [];
        foreach ($reviews as $review) {
            $why = match (true) {
                (int) $review->user_id === (int) $actor->id => 'is '.$this->reviews->own(),
                $review->status !== FinanceReview::READY => 'is '.$review->label().', not ready to pay',
                ! $samePerson && (int) $review->verified_by === (int) $actor->id => 'was verified by you — a second person has to pay it',
                $needsReference && ! $this->reference($lines[$review->id], $payment) => 'has no transaction reference',
                default => $this->reviews->problem($review),
            };
            if ($why !== null) {
                $problems[] = ($names[$review->user_id] ?? 'Employee').' ('.$why.')';
            }
        }
        if ($problems) {
            throw new FinanceException('Nothing was paid: '.implode(', ', array_slice($problems, 0, 5))
                .(count($problems) > 5 ? ' and '.(count($problems) - 5).' more' : '').'.');
        }

        $settlement = SalarySettlement::create([
            'tenant_id' => $tenantId, 'voucher_number' => $this->nextNumber($tenantId),
            'payment_date' => $payment['payment_date'], 'payment_mode' => $payment['payment_mode'],
            'transaction_reference' => $payment['transaction_reference'] ?? null, 'remarks' => $payment['remarks'] ?? null,
            'proof_path' => $proofPath, 'proof_name' => $proofName,
            'total_amount' => Money::fromCents($reviews->sum(fn ($r) => Money::toCents($r->amount))),
            'line_count' => $reviews->count(), 'idempotency_key' => $key, 'settled_by' => $actor->id,
        ]);

        foreach ($reviews as $review) {
            $reference = $this->reference($lines[$review->id], $payment);
            SalarySettlementItem::create([
                'tenant_id' => $tenantId, 'salary_settlement_id' => $settlement->id, 'finance_review_id' => $review->id,
                'monthly_payroll_id' => $review->subject_id, 'active_payroll_id' => $review->subject_id, 'user_id' => $review->user_id,
                'payroll_month' => $review->period, 'amount' => $review->amount, 'transaction_reference' => $reference,
            ]);
            $this->payments->payByFinance(MonthlyPayroll::whereKey($review->subject_id)->firstOrFail(), [
                'payment_date' => $payment['payment_date'], 'payment_mode' => $payment['payment_mode'], 'transaction_reference' => $reference,
            ], $settlement->voucher_number, $actor);
            $this->gate->move($review, FinanceReview::SETTLED, 'paid', $actor, $settlement->voucher_number.($reference ? ' · Ref '.$reference : ''));
        }

        return $settlement;
    }

    /** @param array<string, mixed> $payment */
    private function reference(?string $own, array $payment): ?string
    {
        return filled($own) ? trim($own) : (filled($payment['transaction_reference'] ?? null) ? trim($payment['transaction_reference']) : null);
    }

    /** SV-000001, gapless per company: the row stays locked until the voucher is committed. */
    private function nextNumber(int $tenantId): string
    {
        DB::table('finance_voucher_sequences')->insertOrIgnore(['tenant_id' => $tenantId, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $next = 1 + (int) DB::table('finance_voucher_sequences')->where('tenant_id', $tenantId)->lockForUpdate()->value('last_number');
        DB::table('finance_voucher_sequences')->where('tenant_id', $tenantId)->update(['last_number' => $next, 'updated_at' => now()]);

        return 'SV-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }
}
