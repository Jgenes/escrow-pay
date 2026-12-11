<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Enums\ReleaseStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EscrowRelease extends Model
{
    protected $fillable = [
        'escrow_transaction_id', 'transaction_milestone_id', 'payee_user_id',
        'amount', 'fee_amount', 'currency', 'status', 'idempotency_key',
        'released_by', 'reason', 'dual_approval_state', 'journal_entry_id', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'fee_amount' => 'decimal:2',
            'status' => ReleaseStatus::class,
            'completed_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(TransactionMilestone::class, 'transaction_milestone_id');
    }

    public function payee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payee_user_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
