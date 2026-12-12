<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Application\EstimateTransaction;
use App\Entity\ExtraWork;
use App\Repository\ExtraWorkRepository;
use App\Repository\ProposalRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class AcceptExtraWork
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ProposalRepository $proposals,
        private ExtraWorkRepository $extraWorks,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Null keeps the value of the proposal.
     *
     * @return int the id of the extra work
     */
    public function __invoke(int $proposalId, ?string $description = null, ?string $unit = null, ?Number $qty = null, ?string $note = null): int
    {
        return $this->transaction->run(
            $this->proposals->estimateIdOf($proposalId),
            function () use ($proposalId, $description, $unit, $qty, $note): int {
                $proposal = $this->proposals->get($proposalId);
                $proposal->confirm($this->clock->now());

                $description = trim($description ?? $proposal->description ?? '');
                $unit = trim($unit ?? $proposal->unit ?? '');
                $qty ??= $proposal->qty;
                if ('' === $description || '' === $unit || null === $qty) {
                    throw new RuleViolation(RuleCode::Incomplete, 'Вкажіть опис, одиницю й кількість додаткової роботи.');
                }
                if ($qty <= 0) {
                    throw new RuleViolation(RuleCode::InvalidQuantity, 'Кількість має бути більшою за нуль.');
                }

                $extraWork = new ExtraWork($proposal, $description, $unit, $qty, $note, $this->clock->now());
                $this->extraWorks->add($extraWork);
                $this->entityManager->flush();

                return (int) $extraWork->id;
            },
        );
    }
}
