<?php

declare(strict_types=1);

namespace App\Rule;

use BcMath\Number;

final class Quantity
{
    public static function assertPositive(Number $qty): void
    {
        if ($qty <= 0) {
            throw new RuleViolation(RuleCode::InvalidQuantity, 'Кількість має бути більшою за нуль.');
        }
    }

    /**
     * The first quantity that does not fit into numeric(12,3).
     */
    public static function limit(): Number
    {
        return new Number('1000000000');
    }
}
