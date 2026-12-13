<?php

declare(strict_types=1);

namespace App\Extraction;

use Anthropic\Client;

/**
 * Chooses the model by the settings. An empty key is a normal state: the engineer adds work by hand.
 */
final readonly class LanguageModelFactory
{
    /** Seconds: the model thinks before it answers. */
    private const int TIMEOUT = 300;

    public function __construct(
        private NotConnectedModel $notConnected,
        #[\SensitiveParameter]
        private string $apiKey,
        private string $model,
    ) {
    }

    public function create(): LanguageModel
    {
        $apiKey = trim($this->apiKey);
        if ('' === $apiKey) {
            return $this->notConnected;
        }

        return new ClaudeModel(
            new Client(apiKey: $apiKey, requestOptions: ['timeout' => self::TIMEOUT]),
            $this->model,
        );
    }
}
