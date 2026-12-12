<?php

declare(strict_types=1);

namespace App\Enum;

enum MessageExtractionStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Failed = 'failed';
}
