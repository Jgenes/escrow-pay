<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Enums\FundingStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionFunding extends Model
{
    protected $table = 'transaction_fundings';

    protected $fillable = [
        'escrow_transaction_id', 'payment_attempt_id', 'funded_by', 'amount',
        'currency', 'source', 'status', 'idempotency_key', 'provider_reference', 'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => FundingStatus::class,
            'confirmed_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class, 'payment_attempt_id');
    }

    public function funder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'funded_by');
    }
}
