<?php

declare(strict_types=1);

namespace App\Enum;

enum ActStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Agreed = 'agreed';
    case Cancelled = 'cancelled';
}
