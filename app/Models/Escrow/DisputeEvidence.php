<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisputeEvidence extends Model
{
    protected $fillable = [
        'transaction_dispute_id', 'submitted_by', 'description', 'document_path',
        'document_name', 'document_mime', 'document_size',
    ];

    public function dispute(): BelongsTo
    {
        return $this->belongsTo(TransactionDispute::class, 'transaction_dispute_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
