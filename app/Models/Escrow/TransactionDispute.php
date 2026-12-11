<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Enums\DisputeStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransactionDispute extends Model
{
    protected $fillable = [
        'escrow_transaction_id', 'opened_by', 'reason_code', 'explanation',
        'status', 'assigned_to', 'resolution', 'resolution_split', 'resolved_by',
        'resolved_at', 'response_deadline_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => DisputeStatus::class,
            'resolution_split' => 'array',
            'resolved_at' => 'datetime',
            'response_deadline_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(DisputeEvidence::class, 'transaction_dispute_id');
    }

    public function isResolved(): bool
    {
        return str_starts_with((string) $this->status?->value ?? (string) $this->status, 'RESOLVED')
            || $this->status === DisputeStatus::WITHDRAWN;
    }
}
