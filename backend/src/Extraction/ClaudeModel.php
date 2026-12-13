<?php

declare(strict_types=1);

namespace App\Extraction;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\APITimeoutException;

final readonly class ClaudeModel implements LanguageModel
{
    /** Thinking of the model is a part of these tokens. */
    private const int MAX_TOKENS = 32_000;

    public function __construct(private Client $client, private string $model)
    {
    }

    public function name(): string
    {
        return $this->model;
    }

    public function ask(ExtractionRequest $request): string
    {
        $message = $this->send(json_encode($request, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES));
        if ('refusal' === $message->stopReason) {
            throw new ModelUnavailable('Модель відмовилася відповідати на ці повідомлення. Додайте роботи вручну.');
        }

        // A cut answer is returned too: its text is kept in the history, and the parser refuses it.
        $text = '';
        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text .= $block->text;
            }
        }

        return $text;
    }

    private function send(string $data): BetaMessage
    {
        try {
            $message = $this->client->beta->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: [['role' => 'user', 'content' => $data]],
                model: $this->model,
                // When the safety filter declines a request, the service asks another model itself.
                fallbacks: 'default',
                outputConfig: ['effort' => 'high', 'format' => ['type' => 'json_schema', 'schema' => AnswerSchema::get()]],
                system: ExtractionInstructions::TEXT,
                betas: ['server-side-fallback-2026-07-01'],
                // The messages stay available, so the engineer repeats the run. The SDK would pay for a timeout twice
                // and, after a limit, wait as long as the service says.
                requestOptions: ['maxRetries' => 0],
            );
        } catch (APITimeoutException $error) {
            throw new ModelUnavailable('Модель не відповіла вчасно. Спробуйте ще раз або додайте роботи вручну.', previous: $error);
        } catch (APIConnectionException $error) {
            throw new ModelUnavailable('Немає зв’язку із сервісом моделі. Спробуйте ще раз або додайте роботи вручну.', previous: $error);
        } catch (APIStatusException $error) {
            throw new ModelUnavailable(self::reason($error), previous: $error);
        } catch (\JsonException|\TypeError $error) {
            // The SDK returns what is not a JSON object as it came, and its own return type refuses it.
            throw self::notAMessage($error);
        }

        // The SDK does not check the response: a missing field is an uninitialized property.
        return isset($message->content, $message->stopReason) ? $message : throw self::notAMessage();
    }

    private static function reason(APIStatusException $error): string
    {
        $status = (int) $error->status;

        return match (true) {
            401 === $status => 'Сервіс моделі не прийняв ключ. Перевірте ANTHROPIC_API_KEY.',
            402 === $status => 'Сервіс моделі вимагає оплати. Перевірте баланс.',
            403 === $status => 'Ключ не має прав: до цієї моделі немає доступу.',
            404 === $status => 'Сервіс не знає такої моделі. Перевірте ANTHROPIC_MODEL.',
            429 === $status => 'Вичерпано ліміт запитів до моделі. Спробуйте пізніше або додайте роботи вручну.',
            500 <= $status => 'Сервіс моделі тимчасово недоступний. Спробуйте пізніше або додайте роботи вручну.',
            default => \sprintf('Сервіс моделі відхилив запит (%d): %s', $status, $error->getAPIMessage() ?? 'без пояснення'),
        };
    }

    private static function notAMessage(?\Throwable $previous = null): ModelUnavailable
    {
        return new ModelUnavailable('Сервіс моделі надіслав незрозумілу відповідь. Спробуйте ще раз або додайте роботи вручну.', previous: $previous);
    }
}
