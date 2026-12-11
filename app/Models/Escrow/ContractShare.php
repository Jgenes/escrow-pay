<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A revocable share link for a transaction contract.
 *
 * Anyone holding the unguessable token may open the public, read-only
 * contract summary. The link never allows moving funds or changing any
 * data; parties can revoke it at any time.
 */
class ContractShare extends Model
{
    protected $fillable = [
        'transaction_id',
        'token',
        'created_by',
        'expires_at',
        'revoked_at',
        'view_count',
        'last_viewed_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_viewed_at' => 'datetime',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'transaction_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Shares that still grant access: not revoked and not expired.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->whereNull('revoked_at')
            ->where(function (Builder $q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function shareUrl(): string
    {
        return route('contract.shared', ['token' => $this->token]);
    }
}
