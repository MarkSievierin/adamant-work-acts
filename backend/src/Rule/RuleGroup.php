<?php

declare(strict_types=1);

namespace App\Rule;

/**
 * Why the system refuses: the record does not exist, the input is wrong by itself,
 * or the input is fine but the current state does not allow it.
 */
enum RuleGroup
{
    case NotFound;
    case InvalidInput;
    case NotAllowedNow;
}
