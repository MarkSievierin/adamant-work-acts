<?php

declare(strict_types=1);

namespace App\Command;

use App\Application\Extraction\RunExtraction;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:fail-interrupted-runs', 'Closes the extraction runs that the previous server has not finished.')]
final readonly class FailInterruptedRunsCommand
{
    public function __construct(private RunExtraction $runExtraction)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        foreach ($this->runExtraction->closeInterrupted() as $id) {
            $io->writeln(\sprintf('Run %d was interrupted and is marked as failed.', $id));
        }

        return Command::SUCCESS;
    }
}
