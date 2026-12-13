<?php

declare(strict_types=1);

namespace App\Extraction;

/**
 * PostgreSQL stores only valid UTF-8 without null bytes. A broken answer must be kept too,
 * so the bytes that cannot be stored are written as \xNN.
 */
final class StorableText
{
    /** Skips the characters that can be stored, so only single bad bytes are matched. */
    private const string BAD_BYTE = '/(?:
            [\x01-\x7F]++
            | [\xC2-\xDF][\x80-\xBF]
            | \xE0[\xA0-\xBF][\x80-\xBF]
            | [\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}
            | \xED[\x80-\x9F][\x80-\xBF]
            | \xF0[\x90-\xBF][\x80-\xBF]{2}
            | [\xF1-\xF3][\x80-\xBF]{3}
            | \xF4[\x80-\x8F][\x80-\xBF]{2}
        )(*SKIP)(*FAIL) | [\x00-\xFF]/x';

    public static function of(string $text): string
    {
        return preg_replace_callback(self::BAD_BYTE, static fn (array $byte) => \sprintf('\x%02X', \ord($byte[0])), $text)
            ?? throw new \LogicException(preg_last_error_msg());
    }
}
