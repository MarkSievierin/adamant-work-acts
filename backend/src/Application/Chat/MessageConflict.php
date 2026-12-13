<?php

declare(strict_types=1);

namespace App\Application\Chat;

use App\Import\ChatExportMessage;

/**
 * A known id with other content. The stored message stays.
 */
final readonly class MessageConflict
{
    /**
     * @param array{author: string, sent_at: string}|null $storedForwardedFrom
     */
    public function __construct(
        public ChatExportMessage $received,
        public string $storedAuthor,
        public \DateTimeImmutable $storedSentAt,
        public ?string $storedText,
        public ?array $storedForwardedFrom,
    ) {
    }
}
