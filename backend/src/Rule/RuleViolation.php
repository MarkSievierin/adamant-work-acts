<?php

declare(strict_types=1);

namespace App\Rule;

/**
 * A refusal that the engineer has to see. The message is shown on the screen as it is,
 * the code and the details are for the program.
 */
final class RuleViolation extends \DomainException
{
    /**
     * @param array<string, scalar> $details
     */
    public function __construct(
        public readonly RuleCode $rule,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
