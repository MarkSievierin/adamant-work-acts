<?php

declare(strict_types=1);

namespace App\Application\Chat;

/**
 * New, skipped and conflicting messages add up to the file. Forwards are a part of the new ones.
 */
final readonly class ImportResult
{
    /**
     * @param int                   $forwards        new forwards that are linked to their originals
     * @param list<MessageConflict> $conflicts
     * @param list<CountedForward>  $countedForwards
     */
    public function __construct(
        public int $new,
        public int $skipped,
        public int $forwards,
        public int $forwardsWithoutOriginal,
        public array $conflicts,
        public array $countedForwards,
    ) {
    }
}
