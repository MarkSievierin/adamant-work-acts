<?php

declare(strict_types=1);

namespace App\Tests\Extraction;

use App\Extraction\StorableText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StorableTextTest extends TestCase
{
    #[DataProvider('provideTexts')]
    public function testOnlyBytesThatCannotBeStoredAreReplaced(string $text, string $expected): void
    {
        self::assertSame($expected, StorableText::of($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTexts(): iterable
    {
        yield 'usual text' => ["Штробили 35 м 👍\n", "Штробили 35 м 👍\n"];
        yield 'null byte' => ["35\0м", '35\x00м'];
        yield 'letter cut in half' => ["Щит\xD0", 'Щит\xD0'];
        yield 'emoji cut in the middle' => ["так\xF0\x9F\x91", 'так\xF0\x9F\x91'];
        yield 'half of a surrogate pair' => ["a\xED\xA0\x80b", 'a\xED\xA0\x80b'];
        yield 'overlong slash' => ["\xC0\xAF", '\xC0\xAF'];
    }

    public function testLongText(): void
    {
        $text = str_repeat('Щит повісили. ', 200_000);

        self::assertSame($text.'\x00', StorableText::of($text."\0"));
    }
}
