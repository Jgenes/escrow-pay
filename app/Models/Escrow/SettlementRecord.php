<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SettlementRecord extends Model
{
    protected $fillable = [
        'escrow_release_id', 'provider_code', 'external_reference', 'amount',
        'currency', 'status', 'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'settled_at' => 'datetime',
        ];
    }

    public function release(): BelongsTo
    {
        return $this->belongsTo(EscrowRelease::class, 'escrow_release_id');
    }
}
