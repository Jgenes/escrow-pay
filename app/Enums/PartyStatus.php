<?php

declare(strict_types=1);

namespace App\Enums;

enum PartyStatus: string
{
    case INVITED = 'INVITED';
    case ACCEPTED = 'ACCEPTED';
    case DECLINED = 'DECLINED';
    case REMOVED = 'REMOVED';
}
