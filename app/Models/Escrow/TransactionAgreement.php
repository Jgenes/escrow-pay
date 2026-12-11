<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionAgreement extends Model
{
    protected $fillable = [
        'escrow_transaction_id', 'version', 'content', 'created_by',
        'accepted_by_payer_at', 'accepted_by_payee_at',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'accepted_by_payer_at' => 'datetime',
            'accepted_by_payee_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
