<?php

declare(strict_types=1);

namespace App\Enums;

enum JournalEntryType: string
{
    case FUNDING = 'FUNDING';
    case RELEASE = 'RELEASE';
    case REFUND = 'REFUND';
    case FEE = 'FEE';
    case REVERSAL = 'REVERSAL';
    case ADJUSTMENT = 'ADJUSTMENT';
}
