<?php

declare(strict_types=1);

namespace App\Http\Constraint;

use Symfony\Component\Validator\Constraint;

/**
 * A decimal number in a string, as Decimal::parse() reads it. Its range is checked by the domain.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class DecimalString extends Constraint
{
    public function __construct(public readonly int $scale)
    {
        parent::__construct();
    }
}
