<?php

declare(strict_types=1);

namespace App\Application\Act;

use App\Application\EstimateTransaction;
use App\Entity\Estimate;
use App\Repository\EstimateRepository;
use BcMath\Number;

/**
 * The new price is for new acts only: every act has its own copy of the price.
 */
final readonly class ChangeLinePrice
{
    public function __construct(private EstimateTransaction $transaction, private EstimateRepository $estimates)
    {
    }

    public function __invoke(int $estimateLineId, Number $price): void
    {
        $this->transaction->run(
            $this->estimates->idOfLine($estimateLineId),
            static fn (Estimate $estimate) => $estimate->line($estimateLineId)->changePrice($price),
        );
    }
}
