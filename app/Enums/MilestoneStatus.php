<?php

declare(strict_types=1);

namespace App\Enums;

enum MilestoneStatus: string
{
    case PENDING = 'PENDING';
    case IN_PROGRESS = 'IN_PROGRESS';
    case SUBMITTED = 'SUBMITTED';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case APPROVED = 'APPROVED';
    case REVISION_REQUESTED = 'REVISION_REQUESTED';
    case RELEASED = 'RELEASED';
    case REFUNDED = 'REFUNDED';
    case CANCELLED = 'CANCELLED';
}
