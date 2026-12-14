<?php

declare(strict_types=1);

namespace App\Command;

use App\Application\Extraction\ExtractionResult;
use App\Application\Extraction\RunExtraction;
use App\Repository\EstimateRepository;
use App\Rule\RuleViolation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:extract-proposals', 'Asks the language model about the messages that are not processed yet and saves its proposals.')]
final readonly class ExtractProposalsCommand
{
    public function __construct(private RunExtraction $runExtraction, private EstimateRepository $estimates)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $result = ($this->runExtraction)($this->estimates->onlyId());
        } catch (RuleViolation $violation) {
            $io->error($violation->getMessage());

            return Command::FAILURE;
        }
        if (null === $result) {
            $io->writeln('Nothing to extract: all messages are processed.');
        } else {
            self::report($io, $result);
        }

        return Command::SUCCESS;
    }

    private static function report(SymfonyStyle $io, ExtractionResult $result): void
    {
        $io->writeln(\sprintf(
            'Run %d: %s. Messages saved: %d, failed: %d, processed meanwhile: %d, left for the next run: %d.',
            $result->runId,
            $result->status->value,
            $result->saved,
            \count($result->failures),
            $result->skipped,
            $result->notSent,
        ));
        if (null !== $result->error) {
            $io->warning($result->error);
        }
        // Without an answer all messages have the same reason.
        $messages = [];
        foreach ($result->failures as $failure) {
            $messages[$failure->reason][] = \sprintf('%s (%s)', $failure->externalId, $failure->chat);
        }
        foreach ($messages as $reason => $names) {
            $io->writeln(OutputFormatter::escape(\sprintf('%s: %s', implode(', ', $names), $reason)));
        }
    }
}
