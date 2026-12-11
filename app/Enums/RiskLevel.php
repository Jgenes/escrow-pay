<?php

declare(strict_types=1);

namespace App\Enums;

enum RiskLevel: string
{
    case LOW = 'LOW';
    case MEDIUM = 'MEDIUM';
    case HIGH = 'HIGH';
    case CRITICAL = 'CRITICAL';

    public function requiresManualReview(): bool
    {
        return in_array($this, [self::HIGH, self::CRITICAL], true);
    }
}
