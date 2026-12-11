<?php

declare(strict_types=1);

namespace App\Enums;

enum LedgerAccountType: string
{
    case ASSET = 'ASSET';
    case LIABILITY = 'LIABILITY';
    case EQUITY = 'EQUITY';
    case REVENUE = 'REVENUE';
    case EXPENSE = 'EXPENSE';

    public function normalBalance(): string
    {
        return match ($this) {
            self::ASSET, self::EXPENSE => 'DEBIT',
            self::LIABILITY, self::EQUITY, self::REVENUE => 'CREDIT',
        };
    }
}
