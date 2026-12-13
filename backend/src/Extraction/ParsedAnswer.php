<?php

declare(strict_types=1);

namespace App\Extraction;

/**
 * Every requested message is either in the proposals or in the errors.
 */
final readonly class ParsedAnswer
{
    /**
     * @param array<int, non-empty-list<ParsedProposal>> $proposals by the id of the message
     * @param array<int, string>                         $errors    by the id of the message
     * @param int                                        $unknown   results that belong to no requested message
     */
    public function __construct(
        public array $proposals,
        public array $errors,
        public int $unknown,
    ) {
    }
}
