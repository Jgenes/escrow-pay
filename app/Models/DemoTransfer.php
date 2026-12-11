<?php

namespace App\Models;

use Database\Factories\DemoTransferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'sender_user_id',
    'recipient_user_id',
    'method',
    'provider',
    'recipient_phone',
    'recipient_account_last_four',
    'amount',
    'fee',
    'status',
    'reference',
])]
class DemoTransfer extends Model
{
    /** @use HasFactory<DemoTransferFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'fee' => 'integer',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }
}
