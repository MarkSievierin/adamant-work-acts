<?php

declare(strict_types=1);

namespace App\Application\Act;

use App\Application\EstimateTransaction;
use App\Enum\ActStatus;
use App\Repository\ActRepository;
use Psr\Clock\ClockInterface;

/**
 * Sends, agrees or cancels an act. Cancellation frees the volume by itself: cancelled acts are not counted.
 */
final readonly class ChangeActStatus
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ActRepository $acts,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(int $actId, ActStatus $status): void
    {
        $this->transaction->run(
            $this->acts->estimateIdOf($actId),
            fn () => $this->acts->get($actId)->changeStatus($status, $this->clock->now()),
        );
    }
}
