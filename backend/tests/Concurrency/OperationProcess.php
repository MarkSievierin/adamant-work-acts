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

    private ?string $result = null;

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
     *
     * @param int|null $timeoutSeconds for an operation that must not wait for anything
     */
    public function result(?int $timeoutSeconds = null): string
    {
        if (null !== $timeoutSeconds) {
            $read = [$this->pipes[1]];
            $write = $except = null;
            if (1 !== stream_select($read, $write, $except, $timeoutSeconds)) {
                return 'still waiting';
            }
        }

        return $this->result ??= trim((string) stream_get_contents($this->pipes[1]));
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }
}
