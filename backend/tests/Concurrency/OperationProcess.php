<?php

declare(strict_types=1);

namespace App\Tests\Concurrency;

/**
 * One operation in its own process with its own database connection.
 */
final class OperationProcess
{
    /** @var resource */
    private $process;

    /** @var array<int, resource> */
    private array $pipes = [];

    public function __construct(string $operation, int $id, int $lineId)
    {
        $process = proc_open(
            [\PHP_BINARY, __DIR__.'/operation.php', $operation, (string) $id, (string) $lineId],
            [1 => ['pipe', 'w']],
            $this->pipes,
        );
        \assert(\is_resource($process));
        $this->process = $process;
    }

    /**
     * Waits for the end. An unexpected error is returned as its text, so the failed assertion shows it.
     */
    public function result(): string
    {
        return trim((string) stream_get_contents($this->pipes[1]));
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }
}
