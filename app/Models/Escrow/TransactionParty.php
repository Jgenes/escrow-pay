<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Enums\PartyRole;
use App\Enums\PartyStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionParty extends Model
{
    protected $table = 'transaction_parties';

    protected $fillable = [
        'escrow_transaction_id', 'user_id', 'role', 'status',
        'invitation_email', 'distribution_share', 'invited_at', 'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'role' => PartyRole::class,
            'status' => PartyStatus::class,
            'distribution_share' => 'decimal:4',
            'invited_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
