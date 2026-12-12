<?php

declare(strict_types=1);

namespace App\Enum;

enum ProposalStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';
}
