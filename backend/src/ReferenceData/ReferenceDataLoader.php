<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Entity\ChatMember;
use App\Entity\Estimate;
use BcMath\Number;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Loads the estimate and the chat members. It runs on every start of the application,
 * so a repeated load must not change anything that the engineer has already edited.
 */
final readonly class ReferenceDataLoader
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @return bool false when the estimate of this object is already in the database
     */
    public function loadEstimate(string $json): bool
    {
        /** @var array{object: string, currency: string, vat_rate: string, lines: list<array{id: int, name: string, unit: string, qty: int|float, price: string}>} $data */
        $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        if (null !== $this->entityManager->getRepository(Estimate::class)->findOneBy(['objectName' => $data['object']])) {
            return false;
        }

        $estimate = new Estimate($data['object'], $data['currency'], self::number($data['vat_rate']));
        foreach ($data['lines'] as $line) {
            $estimate->addLine($line['id'], $line['name'], $line['unit'], self::number($line['qty']), self::number($line['price']));
        }

        $this->entityManager->persist($estimate);
        $this->entityManager->flush();

        return true;
    }

    public function loadChatMembers(string $json): void
    {
        /** @var list<array{id: string, name: string, role: string}> $members */
        $members = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        foreach ($members as $member) {
            $existing = $this->entityManager->find(ChatMember::class, $member['id']);
            if (null === $existing) {
                $this->entityManager->persist(new ChatMember($member['id'], $member['name'], $member['role']));
            } else {
                $existing->update($member['name'], $member['role']);
            }
        }

        $this->entityManager->flush();
    }

    private static function number(int|float|string $value): Number
    {
        $value = (string) $value;

        return is_numeric($value) ? new Number($value) : throw new \UnexpectedValueException(\sprintf('"%s" is not a number.', $value));
    }
}
