<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MilestoneDeliverable extends Model
{
    protected $fillable = [
        'transaction_milestone_id', 'name', 'description', 'is_completed',
    ];

    protected function casts(): array
    {
        return [
            'is_completed' => 'boolean',
        ];
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(TransactionMilestone::class, 'transaction_milestone_id');
    }
}
