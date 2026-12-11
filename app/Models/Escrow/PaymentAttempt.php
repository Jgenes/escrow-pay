<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Enums\PaymentAttemptStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    protected $fillable = [
        'escrow_transaction_id', 'user_id', 'provider_code', 'provider_reference',
        'idempotency_key', 'amount', 'currency', 'status', 'initiation_payload',
        'verification_payload', 'failure_reason', 'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => PaymentAttemptStatus::class,
            'initiation_payload' => 'array',
            'verification_payload' => 'array',
            'confirmed_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
