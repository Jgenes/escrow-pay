<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Enums\JournalEntryType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'entry_no', 'type', 'escrow_transaction_id', 'description', 'currency',
        'total_amount', 'idempotency_key', 'reversal_of', 'posted_by', 'posted_at', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => JournalEntryType::class,
            'total_amount' => 'decimal:2',
            'posted_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class, 'journal_entry_id');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reversal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_of');
    }
}
