<?php

declare(strict_types=1);

namespace App\Application\Extraction;

use App\Application\EstimateTransaction;
use App\Enum\ExtractionRunStatus;
use App\Repository\ExtractionRunRepository;
use Psr\Clock\ClockInterface;

/**
 * A run that is still running when the only worker starts belongs to a worker that died.
 * It is not repeated: the answer may have been paid, so the engineer decides.
 */
final readonly class FailInterruptedRuns
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ExtractionRunRepository $runs,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<int> the ids of the runs
     */
    public function __invoke(): array
    {
        $ids = $this->runs->runningIds();
        foreach ($ids as $id) {
            $this->transaction->run($this->runs->estimateIdOf($id), function () use ($id): void {
                $this->runs->get($id)->finish(ExtractionRunStatus::Failed, 'Розбір було перервано. Запустіть його ще раз.', null, $this->clock->now());
            });
        }

        return $ids;
    }
}
