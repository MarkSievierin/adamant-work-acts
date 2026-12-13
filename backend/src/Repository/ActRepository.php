<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Act;
use App\Entity\Estimate;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ActRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(int $id): Act
    {
        return $this->entityManager->find(Act::class, $id) ?? throw self::notFound();
    }

    /**
     * Does not load the act: it has to be read after the estimate is locked.
     */
    public function estimateIdOf(int $id): int
    {
        $estimateId = $this->entityManager->getConnection()->fetchOne('SELECT estimate_id FROM act WHERE id = ?', [$id]);

        return \is_int($estimateId) ? $estimateId : throw self::notFound();
    }

    /**
     * Cancelled acts count too: their numbers are not reused. Safe only while the estimate is locked.
     */
    public function nextNumber(Estimate $estimate): int
    {
        $number = $this->entityManager->getConnection()->fetchOne('SELECT COALESCE(MAX(number), 0) + 1 FROM act WHERE estimate_id = ?', [$estimate->id]);
        \assert(\is_int($number));

        return $number;
    }

    public function add(Act $act): void
    {
        $this->entityManager->persist($act);
    }

    private static function notFound(): RuleViolation
    {
        return new RuleViolation(RuleCode::NotFound, 'Акт не знайдено.');
    }
}
