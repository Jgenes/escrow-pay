<?php

declare(strict_types=1);

namespace App\Enums;

enum PartyRole: string
{
    case BUYER = 'BUYER';
    case SELLER = 'SELLER';
    case CLIENT = 'CLIENT';
    case PROVIDER = 'PROVIDER';
    case CONTRACTOR = 'CONTRACTOR';
    case OBSERVER = 'OBSERVER';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isPayer(): bool
    {
        return in_array($this, [self::BUYER, self::CLIENT], true);
    }

    public function isPayee(): bool
    {
        return in_array($this, [self::SELLER, self::PROVIDER, self::CONTRACTOR], true);
    }
}
