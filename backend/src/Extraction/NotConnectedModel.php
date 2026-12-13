<?php

declare(strict_types=1);

namespace App\Extraction;

/**
 * Stands in when there is no key of a real model. The application works, and a run fails like without network.
 */
final readonly class NotConnectedModel implements LanguageModel
{
    public function name(): string
    {
        return 'not-connected';
    }

    public function ask(ExtractionRequest $request): string
    {
        throw new ModelUnavailable('Мовну модель не підключено. Додайте роботи вручну.');
    }
}
