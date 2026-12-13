<?php

declare(strict_types=1);

namespace App\Tests\Application\Volume;

use App\Application\Act\ChangeActStatus;
use App\Application\Act\ComposeAct;
use App\Application\ReferenceData\LoadEstimate;
use App\Application\Volume\ConfirmProposal;
use App\Enum\ActStatus;
use App\Enum\ProposalKind;
use App\Number\Decimal;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use App\Tests\DatabaseTestCase;
use BcMath\Number;

/**
 * Works on the real estimate of the task. Rows that other parts of the system
 * would create (messages, proposals) are put into the database directly.
 */
abstract class VolumeTestCase extends DatabaseTestCase
{
    private const string NOW = '2026-12-07T18:00:00+02:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->service(LoadEstimate::class)((string) file_get_contents(__DIR__.'/../../../data/koshtorys.json'));
        $this->connection->insert('chat_import', ['estimate_id' => $this->estimateId(), 'filename' => 'chat.json', 'created_at' => self::NOW]);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    protected function estimateId(): int
    {
        return (int) $this->connection->fetchOne('SELECT max(id) FROM estimate');
    }

    protected function lineId(int $lineNo): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM estimate_line WHERE line_no = ?', [$lineNo]);
    }

    protected function message(string $externalId): int
    {
        $id = $this->connection->fetchOne('SELECT id FROM chat_message WHERE external_id = ?', [$externalId]);
        if (false !== $id) {
            return (int) $id;
        }

        $this->connection->insert('chat_message', [
            'estimate_id' => $this->estimateId(),
            'chat_import_id' => $this->connection->fetchOne('SELECT max(id) FROM chat_import'),
            'chat' => 'Вигадана 7 — монтаж', 'external_id' => $externalId, 'author' => 'petro', 'sent_at' => self::NOW,
            'attachments' => '[]', 'extraction_status' => 'done', 'processed_by' => 'model',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    protected function proposal(
        string $message,
        ProposalKind $kind = ProposalKind::Work,
        ?int $line = null,
        ?string $qty = null,
        ?int $related = null,
        ?string $description = null,
        ?string $unit = null,
    ): int {
        $this->connection->insert('proposal', [
            'chat_message_id' => $this->message($message),
            'kind' => $kind->value,
            'estimate_line_id' => null === $line ? null : $this->lineId($line),
            'qty' => $qty,
            'unit' => $unit,
            'related_proposal_id' => $related,
            'description' => $description ?? (ProposalKind::Question === $kind ? 'Який кабель?' : null),
            'reason' => ProposalKind::None === $kind ? 'Робіт немає' : null,
            'approximate' => 'false',
            'status' => 'pending',
            'created_at' => self::NOW,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    protected function confirm(int $proposalId, ?int $line = null, ?string $qty = null, ?string $acknowledgedExcess = null, bool $separateWork = false): void
    {
        $this->service(ConfirmProposal::class)(
            $proposalId,
            null === $line ? null : $this->lineId($line),
            self::number($qty),
            self::number($acknowledgedExcess),
            $separateWork,
        );
    }

    /**
     * @param array<int, string> $lines quantities by the numbers of the estimate lines
     */
    protected function compose(array $lines, string $from = '2026-11-30', string $to = '2026-12-07'): int
    {
        $requested = [];
        foreach ($lines as $line => $qty) {
            $requested[] = ['estimateLineId' => $this->lineId($line), 'qty' => Decimal::parse($qty, Decimal::QTY_SCALE)];
        }

        return $this->composeLines($requested, from: $from, to: $to);
    }

    /**
     * @param list<array{estimateLineId: int, qty: Number}> $lines
     */
    protected function composeLines(array $lines, ?int $estimateId = null, string $from = '2026-11-30', string $to = '2026-12-07'): int
    {
        return $this->service(ComposeAct::class)($estimateId ?? $this->estimateId(), new \DateTimeImmutable($from), new \DateTimeImmutable($to), $lines);
    }

    protected function actHolds(int $line, string $qty, ActStatus $status = ActStatus::Draft): void
    {
        $act = $this->compose([$line => $qty]);
        $path = match ($status) {
            ActStatus::Draft => [],
            ActStatus::Sent, ActStatus::Cancelled => [$status],
            ActStatus::Agreed => [ActStatus::Sent, $status],
        };
        foreach ($path as $step) {
            $this->service(ChangeActStatus::class)($act, $step);
        }
    }

    protected function assertConfirmed(int $line, string $expected): void
    {
        self::assertSame($expected, $this->connection->fetchOne(
            'SELECT trim_scale(COALESCE(sum(qty), 0))::text FROM confirmed_work WHERE revoked_at IS NULL AND estimate_line_id = ?',
            [$this->lineId($line)],
        ), \sprintf('Confirmed volume of line %d', $line));
    }

    protected function assertProposalStatus(string $expected, int $proposalId): void
    {
        self::assertSame($expected, $this->connection->fetchOne('SELECT status FROM proposal WHERE id = ?', [$proposalId]));
    }

    /**
     * Unlike expectException(), lets the test check the state after the refusal.
     */
    protected function assertRefused(RuleCode $code, callable $action): RuleViolation
    {
        try {
            $action();
        } catch (RuleViolation $violation) {
            self::assertSame($code, $violation->rule);

            return $violation;
        }

        self::fail(\sprintf('Expected a refusal with "%s".', $code->value));
    }

    /**
     * @return ($value is null ? null : Number)
     */
    protected static function number(?string $value): ?Number
    {
        return null === $value ? null : Decimal::parse($value, Decimal::QTY_SCALE);
    }
}
