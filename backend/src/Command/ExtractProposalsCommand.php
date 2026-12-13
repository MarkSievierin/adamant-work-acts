<?php

declare(strict_types=1);

namespace App\Command;

use App\Application\Extraction\QueueExtraction;
use App\Repository\EstimateRepository;
use App\Rule\RuleViolation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:extract-proposals', 'Queues an extraction of the messages that are not processed yet. The worker does it.')]
final readonly class ExtractProposalsCommand
{
    public function __construct(private QueueExtraction $queueExtraction, private EstimateRepository $estimates)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $id = ($this->queueExtraction)($this->estimates->onlyId());
        } catch (RuleViolation $violation) {
            $io->error($violation->getMessage());

            return Command::FAILURE;
        }
        $io->writeln(null === $id ? 'Nothing to extract: all messages are processed.' : \sprintf('Run %d is queued.', $id));

        return Command::SUCCESS;
    }
}
