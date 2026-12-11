<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Enums\TransactionStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EscrowTransaction extends Model
{
    protected $fillable = [
        'reference', 'template_id', 'industry', 'transaction_type', 'title',
        'description', 'terms', 'amount', 'funded_amount', 'released_amount',
        'refunded_amount', 'fee_amount', 'currency', 'created_by', 'status',
        'previous_status', 'release_condition', 'allow_partial_release',
        'allow_partial_funding', 'allow_auto_release', 'distribution',
        'invitation_deadline_at', 'funding_deadline_at', 'delivery_deadline_at',
        'review_period_ends_at', 'expires_at', 'funded_at', 'completed_at',
        'cancelled_at', 'risk_level', 'on_hold_by', 'on_hold_reason', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'funded_amount' => 'decimal:2',
            'released_amount' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'fee_amount' => 'decimal:2',
            'terms' => 'array',
            'distribution' => 'array',
            'metadata' => 'array',
            'allow_partial_release' => 'boolean',
            'allow_partial_funding' => 'boolean',
            'allow_auto_release' => 'boolean',
            'invitation_deadline_at' => 'datetime',
            'funding_deadline_at' => 'datetime',
            'delivery_deadline_at' => 'datetime',
            'review_period_ends_at' => 'datetime',
            'expires_at' => 'datetime',
            'funded_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'status' => TransactionStatus::class,
        ];
    }

    /**
     * Apply the shared transaction-list filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilterBy(Builder $query, array $filters): Builder
    {
        if ($search = $filters['search'] ?? null) {
            $term = '%'.$search.'%';

            $query->where(function (Builder $query) use ($term): void {
                $query->where('reference', 'like', $term)
                    ->orWhere('title', 'like', $term)
                    ->orWhereHas('parties', function (Builder $parties) use ($term): void {
                        $parties->where('invitation_email', 'like', $term)
                            ->orWhereHas('user', function (Builder $users) use ($term): void {
                                $users->where('name', 'like', $term)
                                    ->orWhere('email', 'like', $term);
                            });
                    });
            });
        }

        foreach (['status', 'industry', 'currency'] as $field) {
            if ($filters[$field] ?? null) {
                $query->where($field, $filters[$field]);
            }
        }

        if ($filters['created_from'] ?? null) {
            $query->whereDate('created_at', '>=', $filters['created_from']);
        }

        if ($filters['created_to'] ?? null) {
            $query->whereDate('created_at', '<=', $filters['created_to']);
        }

        if (isset($filters['amount_min'])) {
            $query->where('amount', '>=', $filters['amount_min']);
        }

        if (isset($filters['amount_max'])) {
            $query->where('amount', '<=', $filters['amount_max']);
        }

        return $query;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(TransactionTemplate::class, 'template_id');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(TransactionParty::class, 'escrow_transaction_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(TransactionMilestone::class, 'escrow_transaction_id')->orderBy('sequence');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TransactionEvent::class, 'escrow_transaction_id')->orderByDesc('id');
    }

    public function fundings(): HasMany
    {
        return $this->hasMany(TransactionFunding::class, 'escrow_transaction_id');
    }

    public function releases(): HasMany
    {
        return $this->hasMany(EscrowRelease::class, 'escrow_transaction_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(EscrowRefund::class, 'escrow_transaction_id');
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(TransactionDispute::class, 'escrow_transaction_id');
    }

    public function activeDispute(): HasOne
    {
        return $this->hasOne(TransactionDispute::class, 'escrow_transaction_id')
            ->whereIn('status', ['OPEN', 'EVIDENCE_REQUESTED', 'UNDER_REVIEW', 'ESCALATED']);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(TransactionMessage::class, 'escrow_transaction_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TransactionAttachment::class, 'escrow_transaction_id');
    }

    public function amendments(): HasMany
    {
        return $this->hasMany(TransactionAmendment::class, 'escrow_transaction_id');
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(TransactionAgreement::class, 'escrow_transaction_id');
    }

    public function fees(): HasMany
    {
        return $this->hasMany(TransactionFee::class, 'escrow_transaction_id');
    }

    public function riskAssessments(): HasMany
    {
        return $this->hasMany(RiskAssessment::class, 'escrow_transaction_id');
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class, 'escrow_transaction_id');
    }

    /**
     * Funds held in escrow that are not yet released or refunded.
     * Decimal-safe via bcmath; never mixes currencies (single currency per tx).
     */
    public function availableAmount(): string
    {
        return bcsub(
            bcsub((string) $this->funded_amount, (string) $this->released_amount, 2),
            (string) $this->refunded_amount,
            2
        );
    }

    public function fundingProgressPercent(): int
    {
        if (bccomp((string) $this->amount, '0', 2) <= 0) {
            return 100;
        }

        $ratio = bcdiv((string) $this->funded_amount, (string) $this->amount, 4);

        return (int) min(100, bcmul($ratio, '100', 0));
    }

    public function isFullyFunded(): bool
    {
        return bccomp((string) $this->funded_amount, (string) $this->amount, 2) >= 0;
    }
}
