<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionAmendment extends Model
{
    protected $fillable = [
        'escrow_transaction_id', 'requested_by', 'change_set', 'reason', 'status',
        'approved_by', 'approved_at', 'rejected_by', 'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'change_set' => 'array',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
