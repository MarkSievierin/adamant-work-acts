<?php

declare(strict_types=1);

namespace App\Http\Constraint;

use App\Number\Decimal;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

final class DecimalStringValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        \assert($constraint instanceof DecimalString);
        if (null === $value) {
            return;
        }
        \assert(\is_string($value));

        try {
            Decimal::parse($value, $constraint->scale);
        } catch (\UnexpectedValueException) {
            $this->context->addViolation(\sprintf('має бути числом, не більше %d знаків після крапки, наприклад 35.5', $constraint->scale));
        }
    }
}
