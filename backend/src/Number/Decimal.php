<?php

declare(strict_types=1);

namespace App\Number;

use BcMath\Number;

/**
 * The only way for a number from outside (a file, a request, the language model) to get into the system.
 * PostgreSQL rounds extra decimal places silently, so they are refused here.
 */
final class Decimal
{
    public const int MONEY_SCALE = 2;
    public const int QTY_SCALE = 3;
    public const int RATE_SCALE = 4;

    /**
     * @throws \UnexpectedValueException
     */
    public static function parse(int|float|string $value, int $scale): Number
    {
        $value = (string) $value;

        // is_numeric() alone also accepts "1e3" and " 5".
        if (!is_numeric($value) || 1 !== preg_match('/^-?\d+(\.\d+)?$/D', $value)) {
            throw new \UnexpectedValueException(\sprintf('"%s" is not a decimal number.', $value));
        }

        $number = new Number($value);
        $rounded = $number->round($scale);
        if (0 !== $number->compare($rounded)) {
            throw new \UnexpectedValueException(\sprintf('"%s" has more than %d decimal places.', $value, $scale));
        }

        return $rounded;
    }

    /**
     * For optional fields of a request.
     */
    public static function parseOptional(?string $value, int $scale): ?Number
    {
        return null === $value ? null : self::parse($value, $scale);
    }

    /**
     * For texts: 25.000 from the database is 25 for the engineer.
     */
    public static function format(Number $number): string
    {
        $text = (string) $number;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
