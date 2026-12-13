<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What a run did with a message. Skipped: somebody processed the message while the model was answering.
 */
enum MessageOutcome: string
{
    case Saved = 'saved';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
