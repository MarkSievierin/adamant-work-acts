<?php

declare(strict_types=1);

namespace App\Volume;

use BcMath\Number;

final readonly class LineVolume
{
    public Number $available;

    /** Confirmed above the estimate, zero when there is nothing above it. */
    public Number $overEstimate;

    public function __construct(
        public Number $planned,
        public Number $confirmed,
        public Number $inActs,
    ) {
        $this->available = $confirmed - $inActs;
        $this->overEstimate = $confirmed > $planned ? $confirmed - $planned : new Number(0);
    }
}
