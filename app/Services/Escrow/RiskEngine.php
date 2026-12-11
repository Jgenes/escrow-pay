<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\RiskLevel;
use App\Models\Escrow\PaymentAttempt;
use App\Models\Escrow\RiskAssessment;
use App\Models\Escrow\EscrowTransaction;
use App\Models\User;

/**
 * Configurable risk rules. This layer flags transactions for review; it
 * does not claim automated AML compliance — classifications support
 * human compliance workflows and applicable regulatory review.
 */
class RiskEngine
{
    public function assessTransaction(EscrowTransaction $transaction): RiskAssessment
    {
        $triggered = [];
        $score = 0;

        $tzsValue = $this->toTzs((string) $transaction->amount, $transaction->currency);

        if (bccomp($tzsValue, (string) config('escrow.risk.critical_value_amount_tzs'), 2) >= 0) {
            $triggered[] = ['rule' => 'unusual_transaction_value', 'detail' => 'Value at or above the critical review threshold.'];
            $score += 60;
        } elseif (bccomp($tzsValue, (string) config('escrow.risk.high_value_amount_tzs'), 2) >= 0) {
            $triggered[] = ['rule' => 'unusual_transaction_value', 'detail' => 'Value at or above the high-value review threshold.'];
            $score += 30;
        }

        $failedAttempts = PaymentAttempt::query()
            ->where('user_id', $transaction->created_by)
            ->where('status', 'FAILED')
            ->where('created_at', '>=', now()->subHours((int) config('escrow.risk.failed_payment_window_hours')))
            ->count();
        if ($failedAttempts >= (int) config('escrow.risk.failed_payment_threshold')) {
            $triggered[] = ['rule' => 'repeated_failed_payments', 'detail' => $failedAttempts.' failed payment attempts in the window.'];
            $score += 25;
        }

        $recentDisputes = EscrowTransaction::query()
            ->whereHas('parties', fn ($q) => $q->where('user_id', $transaction->created_by))
            ->whereHas('disputes', fn ($q) => $q->where('created_at', '>=', now()->subDays((int) config('escrow.risk.recent_dispute_window_days'))))
            ->count();
        if ($recentDisputes >= (int) config('escrow.risk.dispute_threshold')) {
            $triggered[] = ['rule' => 'multiple_disputed_transactions', 'detail' => $recentDisputes.' disputed transactions in the lookback window.'];
            $score += 25;
        }

        $payerIds = $transaction->parties()->whereIn('role', ['BUYER', 'CLIENT'])->pluck('user_id')->filter()->all();
        $payeeIds = $transaction->parties()->whereIn('role', ['SELLER', 'PROVIDER', 'CONTRACTOR'])->pluck('user_id')->filter()->all();
        if (array_intersect($payerIds, $payeeIds) !== []) {
            $triggered[] = ['rule' => 'mismatched_transaction_details', 'detail' => 'The same user appears on both sides of the transaction.'];
            $score += 40;
        }

        $unverified = $transaction->parties()
            ->whereNotNull('user_id')
            ->whereHas('user', fn ($q) => $q->whereNull('nida_verified_at'))
            ->count();
        if ($unverified > 0) {
            $triggered[] = ['rule' => 'unverified_parties', 'detail' => $unverified.' parties have not completed identity verification.'];
            $score += 10;
        }

        $level = match (true) {
            $score >= (int) config('escrow.risk.critical_score') => RiskLevel::CRITICAL,
            $score >= (int) config('escrow.risk.high_score') => RiskLevel::HIGH,
            $score >= (int) config('escrow.risk.medium_score') => RiskLevel::MEDIUM,
            default => RiskLevel::LOW,
        };

        $assessment = RiskAssessment::query()->create([
            'escrow_transaction_id' => $transaction->id,
            'level' => $level,
            'score' => $score,
            'triggered_rules' => $triggered,
            'status' => $level->requiresManualReview() ? 'REVIEW' : 'CLEARED',
        ]);

        $transaction->update(['risk_level' => $level->value]);

        return $assessment;
    }

    public function clear(RiskAssessment $assessment, User $reviewer, string $notes): RiskAssessment
    {
        if (! $reviewer->hasEscrowAbility('escrow.risk.manage')) {
            throw new \DomainException('Only a compliance officer can clear risk reviews.');
        }

        $assessment->update(['status' => 'CLEARED', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);

        app(AuditLogger::class)->log('escrow.risk.cleared', $assessment, null, ['notes' => $notes], $notes, $reviewer);

        return $assessment;
    }

    private function toTzs(string $amount, string $currency): string
    {
        $currency = strtoupper($currency);
        if ($currency === 'TZS') {
            return $amount;
        }

        $rate = \App\Models\Escrow\ExchangeRate::query()
            ->where('base_currency', $currency)
            ->where('quote_currency', 'TZS')
            ->orderByDesc('effective_at')
            ->value('rate');

        return $rate === null ? '0.00' : bcmul($amount, (string) $rate, 2);
    }
}
