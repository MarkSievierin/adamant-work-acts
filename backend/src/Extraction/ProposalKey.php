<?php

declare(strict_types=1);

namespace App\Extraction;

/**
 * Names a proposal in a request and in an answer: "p123" is a saved one, "17:1" is the first one
 * for message 17 in the same answer. The forms differ, so a proposal that the engineer adds
 * to message 17 meanwhile is never taken for the one of the model.
 */
final readonly class ProposalKey
{
    private function __construct(
        public ?int $savedId,
        public int $message = 0,
        public int $position = 0,
    ) {
    }

    public static function ofSaved(int $proposalId): string
    {
        return 'p'.$proposalId;
    }

    public static function parse(string $key): ?self
    {
        if (1 === preg_match('/^p([1-9]\d{0,9})$/D', $key, $parts)) {
            return new self((int) $parts[1]);
        }
        if (1 === preg_match('/^([1-9]\d{0,9}):([1-9]\d{0,3})$/D', $key, $parts)) {
            return new self(null, (int) $parts[1], (int) $parts[2]);
        }

        return null;
    }
}
