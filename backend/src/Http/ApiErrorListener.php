<?php

declare(strict_types=1);

namespace App\Http;

use App\Rule\RuleGroup;
use App\Rule\RuleViolation;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * The only place that writes refusals: {"error": {"code", "message", "details"}}.
 * Runs after Symfony has logged the error and before it would show its own page.
 */
#[AsEventListener(priority: -64)]
final readonly class ApiErrorListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $event->setResponse(self::response($event->getThrowable()));
    }

    private static function response(\Throwable $error): JsonResponse
    {
        if ($error instanceof RuleViolation) {
            return self::refusal(self::status($error->rule->group()), $error->rule->value, $error->getMessage(), $error->details);
        }
        if ($error instanceof ExtraAttributesException) {
            return self::unknownFields($error->getExtraAttributes());
        }
        if ($error->getPrevious() instanceof ValidationFailedException) {
            return self::wrongFields($error->getPrevious()->getViolations());
        }

        return match ($error instanceof HttpExceptionInterface ? $error->getStatusCode() : null) {
            Response::HTTP_NOT_FOUND => self::refusal(Response::HTTP_NOT_FOUND, 'not_found', 'Такої адреси немає.'),
            Response::HTTP_METHOD_NOT_ALLOWED => self::refusal(Response::HTTP_METHOD_NOT_ALLOWED, 'method_not_allowed', 'Ця адреса не підтримує такої дії.'),
            Response::HTTP_BAD_REQUEST, Response::HTTP_UNSUPPORTED_MEDIA_TYPE, Response::HTTP_UNPROCESSABLE_ENTITY => self::invalidRequest('Запит має бути об’єктом у форматі JSON.', []),
            default => self::refusal(Response::HTTP_INTERNAL_SERVER_ERROR, 'internal_error', 'Сталася помилка на сервері. Спробуйте ще раз пізніше.'),
        };
    }

    private static function status(RuleGroup $group): int
    {
        return match ($group) {
            RuleGroup::NotFound => Response::HTTP_NOT_FOUND,
            RuleGroup::InvalidInput => Response::HTTP_UNPROCESSABLE_ENTITY,
            RuleGroup::NotAllowedNow => Response::HTTP_CONFLICT,
        };
    }

    /**
     * @param array<string> $names as they were sent
     */
    private static function unknownFields(array $names): JsonResponse
    {
        $names = array_values($names);

        return self::invalidRequest(\sprintf('Невідоме поле: "%s".', implode('", "', $names)), $names);
    }

    private static function wrongFields(ConstraintViolationListInterface $violations): JsonResponse
    {
        $problems = [];
        foreach ($violations as $violation) {
            // The paths have the names of PHP properties.
            $field = strtolower((string) preg_replace('/[A-Z]/', '_$0', $violation->getPropertyPath()));
            // Serializer reports a missing field and a wrong type without a constraint and in English.
            $problems[$field] ??= null === $violation->getConstraint() ? 'не заповнене або має неправильне значення' : (string) $violation->getMessage();
        }
        $texts = array_map(static fn (string $field, string $problem) => \sprintf('Поле "%s" %s.', $field, $problem), array_keys($problems), $problems);

        return self::invalidRequest(implode(' ', $texts), array_keys($problems));
    }

    /**
     * @param list<string> $fields
     */
    private static function invalidRequest(string $message, array $fields): JsonResponse
    {
        return self::refusal(Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid_request', $message, ['fields' => $fields]);
    }

    /**
     * @param array<string, mixed> $details
     */
    private static function refusal(int $status, string $code, string $message, array $details = []): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message, 'details' => [] === $details ? new \stdClass() : $details]], $status);
    }
}
