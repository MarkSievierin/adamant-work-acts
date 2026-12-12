<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Invalid means that the model answered, but the answer cannot be used.
 */
enum ExtractionRunStatus: string
{
    case Ok = 'ok';
    case Failed = 'failed';
    case Invalid = 'invalid';
}
