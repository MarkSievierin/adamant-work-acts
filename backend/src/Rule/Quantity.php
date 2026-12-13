<?php

declare(strict_types=1);

namespace App\Rule;

use App\Number\Decimal;
use BcMath\Number;

final class Quantity
{
    /**
     * @param int|null $lineNo the line that the engineer has to find among several
     */
    public static function assertValid(Number $qty, ?int $lineNo = null): void
    {
        $problem = match (true) {
            $qty <= 0 => 'кількість має бути більшою за нуль.',
            // PostgreSQL would round extra decimal places silently.
            0 !== $qty->compare($qty->round(Decimal::QTY_SCALE)) => 'кількість може мати не більше трьох знаків після коми.',
            $qty >= self::limit() => 'кількість завелика.',
            default => null,
        };
        if (null === $problem) {
            return;
        }

        throw null === $lineNo
            ? new RuleViolation(RuleCode::InvalidQuantity, mb_ucfirst($problem))
            : new RuleViolation(RuleCode::InvalidQuantity, \sprintf('Рядок %d: %s', $lineNo, $problem), ['line_no' => $lineNo]);
    }

    /**
     * The first quantity that does not fit into numeric(12,3).
     */
    public static function limit(): Number
    {
        return new Number('1000000000');
    }
}
