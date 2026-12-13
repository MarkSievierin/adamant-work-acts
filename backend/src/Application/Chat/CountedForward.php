<?php

declare(strict_types=1);

namespace App\Application\Chat;

use BcMath\Number;

/**
 * A warning: the original has come after the engineer counted this volume for its forward.
 */
final readonly class CountedForward
{
    public function __construct(
        public string $original,
        public string $forward,
        public int $lineNo,
        public Number $qty,
        public string $unit,
    ) {
    }
}
