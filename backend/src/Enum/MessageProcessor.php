<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Who set the status "done" of a message. The import closes forwards without the model.
 */
enum MessageProcessor: string
{
    case Import = 'import';
    case Model = 'model';
    case Engineer = 'engineer';
}
