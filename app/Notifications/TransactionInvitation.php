<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Escrow\EscrowTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TransactionInvitation extends Notification
{
    use Queueable;

    public function __construct(public readonly EscrowTransaction $transaction) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'You are invited to transaction '.$this->transaction->reference,
            'transaction_reference' => $this->transaction->reference,
            'transaction_id' => $this->transaction->id,
            'link' => route('escrow.show', $this->transaction),
        ];
    }
}
