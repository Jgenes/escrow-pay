<?php

declare(strict_types=1);

namespace App\Enums;

enum ReleaseStatus: string
{
    case PENDING = 'PENDING';
    case COMPLETED = 'COMPLETED';
    case FAILED = 'FAILED';
    case REVERSED = 'REVERSED';
}
