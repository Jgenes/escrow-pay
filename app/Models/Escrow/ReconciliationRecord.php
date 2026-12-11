<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class ReconciliationRecord extends Model
{
    protected $fillable = [
        'provider_code', 'external_reference', 'provider_amount', 'internal_amount',
        'currency', 'status', 'details',
    ];

    protected function casts(): array
    {
        return [
            'provider_amount' => 'decimal:2',
            'internal_amount' => 'decimal:2',
            'details' => 'array',
        ];
    }
}
