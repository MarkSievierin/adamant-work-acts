<?php

declare(strict_types=1);

namespace App\Application\Extraction;

final readonly class MessageFailure
{
    public function __construct(
        public string $chat,
        public string $externalId,
        public string $reason,
    ) {
    }
}
