<?php

declare(strict_types=1);

namespace App\Command;

use App\Application\ReferenceData\LoadChatMembers;
use App\Application\ReferenceData\LoadEstimate;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:load-reference-data', 'Loads the estimate and the chat members. Safe to run again.')]
final readonly class LoadReferenceDataCommand
{
    public function __construct(
        private LoadEstimate $loadEstimate,
        private LoadChatMembers $loadChatMembers,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Path to the estimate, JSON')] string $estimateFile,
        #[Argument('Path to the chat members, JSON')] string $membersFile,
    ): int {
        $isNew = ($this->loadEstimate)($this->read($estimateFile));
        ($this->loadChatMembers)($this->read($membersFile));

        $io->writeln($isNew ? 'The estimate is loaded.' : 'The estimate is already loaded, nothing changed.');

        return Command::SUCCESS;
    }

    private function read(string $path): string
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        return false !== $content ? $content : throw new \RuntimeException(\sprintf('Cannot read the file "%s".', $path));
    }
}
