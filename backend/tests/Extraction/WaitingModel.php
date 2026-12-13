<?php

declare(strict_types=1);

namespace App\Tests\Extraction;

use App\Extraction\ExtractionRequest;
use App\Extraction\LanguageModel;
use App\Extraction\RequestedMessage;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

/**
 * Answers when the test lets it: the test holds an advisory lock, and the model waits for it.
 * Then both processes of a test are surely asking at the same time.
 */
final readonly class WaitingModel implements LanguageModel
{
    public const int LOCK = 20261213;

    public function __construct(private Connection $connection)
    {
    }

    public function name(): string
    {
        return 'waiting';
    }

    public function ask(ExtractionRequest $request): string
    {
        // Its own connection: the one of the application must stay free of locks while the model is thinking.
        $waiting = DriverManager::getConnection($this->connection->getParams());
        $waiting->executeQuery('SELECT pg_advisory_lock_shared(?)', [self::LOCK]);
        $waiting->close();

        return json_encode(['messages' => array_map(
            static fn (RequestedMessage $message) => ['message' => $message->message, 'proposals' => [['kind' => 'work', 'line' => 1, 'qty' => 40]]],
            $request->messages,
        )], \JSON_THROW_ON_ERROR);
    }
}
