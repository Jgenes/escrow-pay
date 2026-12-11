<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificationProfile extends Model
{
    protected $fillable = [
        'user_id', 'type', 'status', 'legal_name', 'document_type', 'document_path',
        'business_details', 'beneficial_owners', 'reviewed_by', 'reviewed_at', 'review_notes',
    ];

    protected function casts(): array
    {
        return [
            'business_details' => 'array',
            'beneficial_owners' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
