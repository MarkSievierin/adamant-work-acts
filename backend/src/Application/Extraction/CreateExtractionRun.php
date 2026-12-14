<?php

declare(strict_types=1);

namespace App\Application\Extraction;

use App\Application\EstimateTransaction;
use App\Entity\Estimate;
use App\Entity\ExtractionRun;
use App\Repository\ChatMessageRepository;
use App\Repository\ExtractionRunRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The first step of an extraction. The run is committed before the model is asked, so others can see it.
 */
final readonly class CreateExtractionRun
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ChatMessageRepository $messages,
        private ExtractionRunRepository $runs,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return int|null the id of the run, null when there is nothing to extract
     */
    public function __invoke(int $estimateId): ?int
    {
        return $this->transaction->run($estimateId, function (Estimate $estimate) use ($estimateId): ?int {
            if ($this->runs->hasActive($estimate)) {
                throw new RuleViolation(RuleCode::ExtractionActive, 'Розбір уже триває. Дочекайтеся його завершення.');
            }
            if (0 === $this->messages->countToExtract($estimateId)) {
                return null;
            }

            $run = new ExtractionRun($estimate, $this->clock->now());
            $this->runs->add($run);
            $this->entityManager->flush();

            return (int) $run->id;
        });
    }
}
