<?php

declare(strict_types=1);

namespace App\Extraction;

/**
 * Everything the model gets. Plain values: the entities may change while the model is answering.
 */
final readonly class ExtractionRequest
{
    /**
     * @param list<RequestedLine>              $lines
     * @param list<RequestedMember>            $members
     * @param non-empty-list<RequestedMessage> $messages to extract, the oldest first
     * @param list<RequestedMessage>           $context  already processed, the oldest first
     */
    public function __construct(
        public array $lines,
        public array $members,
        public array $messages,
        public array $context,
    ) {
    }
}
