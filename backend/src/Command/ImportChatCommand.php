<?php

declare(strict_types=1);

namespace App\Command;

use App\Application\Chat\ImportChat;
use App\Number\Decimal;
use App\Repository\EstimateRepository;
use App\Rule\RuleViolation;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:import-chat', 'Imports a chat export. Safe to run again.')]
final readonly class ImportChatCommand
{
    public function __construct(private ImportChat $importChat, private EstimateRepository $estimates)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Path to the chat export, JSON')] string $file): int
    {
        $json = is_file($file) ? file_get_contents($file) : false;
        if (false === $json) {
            $io->error(\sprintf('Cannot read the file "%s".', $file));

            return Command::FAILURE;
        }

        try {
            $result = ($this->importChat)($this->estimates->onlyId(), basename($file), $json);
        } catch (RuleViolation $violation) {
            $io->error($violation->getMessage());

            return Command::FAILURE;
        }

        $io->writeln(\sprintf(
            'New: %d, skipped: %d, conflicts: %d. Forwards: %d linked, %d without an original.',
            $result->new,
            $result->skipped,
            \count($result->conflicts),
            $result->forwards,
            $result->forwardsWithoutOriginal,
        ));
        foreach ($result->conflicts as $conflict) {
            $io->warning(\sprintf('%s is already stored with other content and was not changed.', $conflict->received->externalId));
        }
        foreach ($result->countedForwards as $counted) {
            $io->warning(\sprintf(
                '%s is the original of the forward %s, for which line %d already has %s %s.',
                $counted->original,
                $counted->forward,
                $counted->lineNo,
                Decimal::format($counted->qty),
                $counted->unit,
            ));
        }

        return Command::SUCCESS;
    }
}
