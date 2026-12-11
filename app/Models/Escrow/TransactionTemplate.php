<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransactionTemplate extends Model
{
    protected $fillable = [
        'code', 'industry', 'name', 'description', 'transaction_type',
        'default_milestones', 'required_fields', 'config', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_milestones' => 'array',
            'required_fields' => 'array',
            'config' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(EscrowTransaction::class, 'template_id');
    }
}
