<?php

declare(strict_types=1);

namespace App\Extraction;

/**
 * Without the price: the model does not need it, so it does not leave the system.
 */
final readonly class RequestedLine
{
    public function __construct(
        public int $line,
        public string $name,
        public string $unit,
    ) {
    }
}
