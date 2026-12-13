<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * PHP reads an empty JSON list and an empty JSON object as the same array, so Serializer
 * would take "[]" for a request without fields: "confirm as it is".
 */
#[AsEventListener]
final readonly class JsonObjectListener
{
    public function __invoke(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        // Any other type is refused by the controller that expects JSON. An uploaded file is not our business.
        if ('json' !== $request->getContentTypeFormat()) {
            return;
        }

        $body = $request->getContent();
        if ('' !== $body && !str_starts_with(ltrim($body), '{')) {
            throw new UnprocessableEntityHttpException('The body is not a JSON object.');
        }
    }
}
