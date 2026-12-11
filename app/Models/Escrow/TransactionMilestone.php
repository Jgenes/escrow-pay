<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Enums\MilestoneStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransactionMilestone extends Model
{
    protected $fillable = [
        'escrow_transaction_id', 'sequence', 'name', 'description', 'amount',
        'currency', 'due_date', 'acceptance_criteria', 'status', 'released_amount',
        'submitted_at', 'approved_at', 'released_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'released_amount' => 'decimal:2',
            'due_date' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'released_at' => 'datetime',
            'status' => MilestoneStatus::class,
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(MilestoneDeliverable::class, 'transaction_milestone_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TransactionAttachment::class, 'transaction_milestone_id');
    }

    public function releasableAmount(): string
    {
        return bcsub((string) $this->amount, (string) $this->released_amount, 2);
    }
}
