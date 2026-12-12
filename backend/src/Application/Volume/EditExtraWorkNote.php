<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Repository\ExtraWorkRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Does not lock the estimate: a note changes neither volume nor acts.
 */
final readonly class EditExtraWorkNote
{
    public function __construct(private ExtraWorkRepository $extraWorks, private EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(int $extraWorkId, ?string $note): void
    {
        $this->extraWorks->get($extraWorkId)->editNote($note);
        $this->entityManager->flush();
    }
}
