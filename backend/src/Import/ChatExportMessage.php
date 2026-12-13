<?php

declare(strict_types=1);

namespace App\Import;

/**
 * One message of a chat export, checked but not saved yet.
 */
final readonly class ChatExportMessage
{
    /**
     * @param array{author: string, sent_at: string}|null $forwardedFrom
     * @param list<string>                                $attachments
     */
    public function __construct(
        public string $chat,
        public string $externalId,
        public string $author,
        public \DateTimeImmutable $sentAt,
        public ?string $text,
        public ?array $forwardedFrom,
        public array $attachments,
    ) {
    }
}
