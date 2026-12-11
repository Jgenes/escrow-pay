<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionFee extends Model
{
    protected $fillable = [
        'escrow_transaction_id', 'escrow_release_id', 'type', 'basis_points',
        'amount', 'currency',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function release(): BelongsTo
    {
        return $this->belongsTo(EscrowRelease::class, 'escrow_release_id');
    }
}
