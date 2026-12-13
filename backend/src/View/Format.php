<?php

declare(strict_types=1);

namespace App\View;

use App\Application\Chat\ImportChat;
use App\Number\Decimal;
use BcMath\Number;

/**
 * Values of the database as the screen gets them. Money needs no change: "16.87" is already a string.
 */
final class Format
{
    /**
     * 35.500 is "35.5".
     *
     * @param numeric-string|null $qty
     *
     * @return ($qty is null ? null : string)
     */
    public static function quantity(?string $qty): ?string
    {
        return null === $qty ? null : Decimal::format(new Number($qty));
    }

    /**
     * In the time zone of the object, whatever the server has.
     *
     * @return ($time is null ? null : string)
     */
    public static function time(string|\DateTimeImmutable|null $time): ?string
    {
        if (null === $time) {
            return null;
        }

        return (\is_string($time) ? new \DateTimeImmutable($time) : $time)->setTimezone(new \DateTimeZone(ImportChat::TIME_ZONE))->format(\DATE_ATOM);
    }

    /**
     * @param array{author: string, sent_at: string}|null $source the first author and time of a forward
     *
     * @return array{author: string, sent_at: string}|null
     */
    public static function source(?array $source): ?array
    {
        return null === $source ? null : ['author' => $source['author'], 'sent_at' => self::time($source['sent_at'])];
    }
}
