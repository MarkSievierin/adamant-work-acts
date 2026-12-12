<?php

declare(strict_types=1);

namespace App\Application\ReferenceData;

use App\Import\EstimateParser;
use App\Repository\EstimateRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Runs on every start of the application, so it must not change an estimate
 * whose prices the engineer may have already edited.
 */
final readonly class LoadEstimate
{
    public function __construct(
        private EstimateParser $parser,
        private EstimateRepository $estimates,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @return bool false when the estimate of this object is already in the system
     */
    public function __invoke(string $json): bool
    {
        $estimate = $this->parser->parse($json);
        if ($this->estimates->existsForObject($estimate->objectName)) {
            return false;
        }

        $this->estimates->add($estimate);
        $this->entityManager->flush();

        return true;
    }
}
