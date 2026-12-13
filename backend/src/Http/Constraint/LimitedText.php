<?php

declare(strict_types=1);

namespace App\Http\Constraint;

use Symfony\Component\Validator\Constraint;

/**
 * A text that the database accepts: not too long and without null bytes.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class LimitedText extends Constraint
{
    public const int UNIT = 16;
    /** The columns have no limit, but a longer text is a mistake. */
    public const int DESCRIPTION = 2000;

    public function __construct(public readonly int $max)
    {
        parent::__construct();
    }
}
