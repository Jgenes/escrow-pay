<?php

declare(strict_types=1);

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionAttachment extends Model
{
    protected $fillable = [
        'escrow_transaction_id', 'transaction_milestone_id', 'uploaded_by',
        'category', 'document_path', 'document_name', 'document_mime',
        'document_size', 'description',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(EscrowTransaction::class, 'escrow_transaction_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(TransactionMilestone::class, 'transaction_milestone_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
