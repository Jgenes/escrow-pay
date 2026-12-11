<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Enums\ReleaseStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EscrowRefund extends Model
{
    protected $fillable = [
        'escrow_transaction_id', 'payer_user_id', 'amount', 'currency', 'status',
        'idempotency_key', 'refunded_by', 'reason', 'journal_entry_id', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => ReleaseStatus::class,
            'completed_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_user_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
