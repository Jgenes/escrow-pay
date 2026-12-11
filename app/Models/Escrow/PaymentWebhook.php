<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class PaymentWebhook extends Model
{
    protected $fillable = [
        'provider_code', 'event_id', 'signature', 'payload', 'status',
        'error', 'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
