<?php

declare(strict_types=1);

namespace App\Enums;

enum TransactionStatus: string
{
    case DRAFT = 'DRAFT';
    case INVITATION_PENDING = 'INVITATION_PENDING';
    case ACCEPTED = 'ACCEPTED';
    case AWAITING_FUNDING = 'AWAITING_FUNDING';
    case PAYMENT_PROCESSING = 'PAYMENT_PROCESSING';
    case FUNDED = 'FUNDED';
    case IN_PROGRESS = 'IN_PROGRESS';
    case EVIDENCE_SUBMITTED = 'EVIDENCE_SUBMITTED';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case REVISION_REQUESTED = 'REVISION_REQUESTED';
    case PARTIALLY_RELEASED = 'PARTIALLY_RELEASED';
    case RELEASE_PENDING = 'RELEASE_PENDING';
    case COMPLETED = 'COMPLETED';
    case DISPUTED = 'DISPUTED';
    case REFUND_PENDING = 'REFUND_PENDING';
    case PARTIALLY_REFUNDED = 'PARTIALLY_REFUNDED';
    case REFUNDED = 'REFUNDED';
    case CANCELLED = 'CANCELLED';
    case EXPIRED = 'EXPIRED';
    case ON_HOLD = 'ON_HOLD';

    /**
     * @return list<self>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return ucwords(strtolower(str_replace('_', ' ', $this->value)));
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::COMPLETED, self::REFUNDED, self::CANCELLED, self::EXPIRED], true);
    }

    public function isFunded(): bool
    {
        return in_array($this, [
            self::FUNDED,
            self::IN_PROGRESS,
            self::EVIDENCE_SUBMITTED,
            self::UNDER_REVIEW,
            self::REVISION_REQUESTED,
            self::PARTIALLY_RELEASED,
            self::RELEASE_PENDING,
            self::DISPUTED,
            self::REFUND_PENDING,
            self::PARTIALLY_REFUNDED,
            self::ON_HOLD,
        ], true);
    }
}
