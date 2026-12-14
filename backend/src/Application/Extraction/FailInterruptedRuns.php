<?php

declare(strict_types=1);

namespace App\Application\Extraction;

use App\Repository\ExtractionRunRepository;
use Psr\Clock\ClockInterface;

/**
 * A run that is still running when nobody works belongs to a request that died. Call it only with the lock
 * of RunExtraction. The run is not repeated: the answer may have been paid, so the engineer decides.
 */
final readonly class FailInterruptedRuns
{
    public function __construct(private ExtractionRunRepository $runs, private ClockInterface $clock)
    {
    }

    /**
     * @return list<int> the ids of the runs
     */
    public function __invoke(): array
    {
        return $this->runs->failRunning('Розбір було перервано. Запустіть його ще раз.', $this->clock->now());
    }
}
