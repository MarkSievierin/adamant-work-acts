<?php

declare(strict_types=1);

namespace App\Repository;

use BcMath\Number;

final readonly class LineVolume
{
    public Number $available;

    public function __construct(
        public Number $planned,
        public Number $confirmed,
        public Number $inActs,
    ) {
        $this->available = $confirmed - $inActs;
    }
}
