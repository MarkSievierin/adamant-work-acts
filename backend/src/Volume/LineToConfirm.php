<?php

declare(strict_types=1);

namespace App\Volume;

use App\Entity\EstimateLine;

/**
 * The line that gets the volume when the engineer confirms a proposal without choosing a line.
 * The list of messages shows it, and ConfirmProposal uses it.
 */
final class LineToConfirm
{
    /**
     * A correction that repeats the line of its original says nothing about the line,
     * so the choice of the engineer stays.
     *
     * @template T of EstimateLine|int
     *
     * @param T|null $proposed the line of the proposal itself
     * @param T|null $original the line proposed for the corrected work, null when this is not a correction
     * @param T|null $counted  the line that has the volume of the corrected work now
     *
     * @return T|null null when the engineer has to choose
     */
    public static function choose(EstimateLine|int|null $proposed, EstimateLine|int|null $original, EstimateLine|int|null $counted): EstimateLine|int|null
    {
        if (null !== $proposed && $proposed !== $original) {
            return $proposed;
        }

        return $counted ?? $original;
    }
}
