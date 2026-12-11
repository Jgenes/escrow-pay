<?php

declare(strict_types=1);

namespace App\Enums;

enum FundingStatus: string
{
    case PENDING = 'PENDING';
    case CONFIRMED = 'CONFIRMED';
    case FAILED = 'FAILED';
    case REVERSED = 'REVERSED';
}
