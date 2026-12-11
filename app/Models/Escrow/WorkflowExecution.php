<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowExecution extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'workflow_rule_id', 'escrow_transaction_id', 'status', 'context', 'error', 'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'executed_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(WorkflowRule::class, 'workflow_rule_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }
}
