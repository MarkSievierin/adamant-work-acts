<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Failed means that there was no answer. Invalid means that the model answered, but nothing could be saved.
 */
enum ExtractionRunStatus: string
{
    case Ok = 'ok';
    case Partial = 'partial';
    case Failed = 'failed';
    case Invalid = 'invalid';
}
