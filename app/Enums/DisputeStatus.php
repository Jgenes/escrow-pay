<?php

declare(strict_types=1);

namespace App\Enums;

enum DisputeStatus: string
{
    case OPEN = 'OPEN';
    case EVIDENCE_REQUESTED = 'EVIDENCE_REQUESTED';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case ESCALATED = 'ESCALATED';
    case RESOLVED_RELEASE = 'RESOLVED_RELEASE';
    case RESOLVED_REFUND = 'RESOLVED_REFUND';
    case RESOLVED_SPLIT = 'RESOLVED_SPLIT';
    case WITHDRAWN = 'WITHDRAWN';
}
