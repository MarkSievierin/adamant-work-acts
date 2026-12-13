<?php

declare(strict_types=1);

namespace App\Http\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

final class LimitedTextValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        \assert($constraint instanceof LimitedText);
        if (null === $value) {
            return;
        }
        \assert(\is_string($value));

        if (mb_strlen($value) > $constraint->max) {
            $this->context->addViolation(\sprintf('може мати не більше %d символів', $constraint->max));
        } elseif (str_contains($value, "\0")) {
            $this->context->addViolation('містить недопустимий символ');
        }
    }
}
