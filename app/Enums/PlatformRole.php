<?php

declare(strict_types=1);

namespace App\Enums;

enum PlatformRole: string
{
    case SUPER_ADMIN = 'SUPER_ADMIN';
    case FINANCE_ADMIN = 'FINANCE_ADMIN';
    case COMPLIANCE_OFFICER = 'COMPLIANCE_OFFICER';
    case DISPUTE_OFFICER = 'DISPUTE_OFFICER';
    case SUPPORT_AGENT = 'SUPPORT_AGENT';
    case BUSINESS_USER = 'BUSINESS_USER';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isStaff(): bool
    {
        return in_array($this, [
            self::SUPER_ADMIN,
            self::FINANCE_ADMIN,
            self::COMPLIANCE_OFFICER,
            self::DISPUTE_OFFICER,
            self::SUPPORT_AGENT,
        ], true);
    }

    public function label(): string
    {
        return ucwords(strtolower(str_replace('_', ' ', $this->value)));
    }
}
