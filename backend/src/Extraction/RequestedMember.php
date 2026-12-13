<?php

declare(strict_types=1);

namespace App\Extraction;

final readonly class RequestedMember
{
    public function __construct(
        public string $author,
        public string $name,
        public string $role,
    ) {
    }
}
