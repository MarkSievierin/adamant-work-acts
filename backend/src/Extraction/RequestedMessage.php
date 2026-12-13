<?php

declare(strict_types=1);

namespace App\Extraction;

final readonly class RequestedMessage
{
    /**
     * @param int                     $message     the id in the database: the external id repeats in other chats
     * @param string                  $sentAt      in the time zone of the object, so "yesterday" is clear
     * @param list<string>            $attachments
     * @param list<RequestedProposal> $proposals   empty when the message is not processed yet
     */
    public function __construct(
        public int $message,
        public string $chat,
        public string $author,
        public string $sentAt,
        public ?string $text,
        public array $attachments,
        public array $proposals = [],
    ) {
    }
}
