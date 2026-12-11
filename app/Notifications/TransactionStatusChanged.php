<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TransactionStatus;
use App\Models\Escrow\EscrowTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TransactionStatusChanged extends Notification
{
    use Queueable;

    public function __construct(
        public readonly EscrowTransaction $transaction,
        public readonly TransactionStatus $from,
        public readonly TransactionStatus $to,
        public readonly ?string $reason = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Transaction '.$this->transaction->reference.' is now '.strtolower($this->to->label()),
            'transaction_reference' => $this->transaction->reference,
            'transaction_id' => $this->transaction->id,
            'from' => $this->from->value,
            'to' => $this->to->value,
            'reason' => $this->reason,
            'link' => route('escrow.show', $this->transaction),
        ];
    }
}
