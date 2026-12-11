<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class PaymentProvider extends Model
{
    protected $fillable = [
        'code', 'name', 'driver', 'capabilities', 'config', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'config' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
