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
}
