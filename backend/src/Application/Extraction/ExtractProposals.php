<?php

declare(strict_types=1);

namespace App\Application\Extraction;

use App\Application\EstimateTransaction;
use App\Entity\ChatMessage;
use App\Entity\EstimateLine;
use App\Entity\ExtractionRun;
use App\Entity\ExtractionRunMessage;
use App\Entity\Proposal;
use App\Enum\ExtractionRunStatus;
use App\Enum\MessageExtractionStatus;
use App\Enum\MessageOutcome;
use App\Enum\MessageProcessor;
use App\Enum\ProposalKind;
use App\Extraction\AnswerParser;
use App\Extraction\ExtractionRequest;
use App\Extraction\InvalidProposal;
use App\Extraction\LanguageModel;
use App\Extraction\ModelUnavailable;
use App\Extraction\ParsedAnswer;
use App\Extraction\ParsedProposal;
use App\Extraction\ProposalKey;
use App\Extraction\StorableText;
use App\Extraction\UnreadableAnswer;
use App\Repository\ChatMessageRepository;
use App\Repository\ExtractionRunRepository;
use App\Repository\ProposalRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Works on a created run: asks the model about the messages that are not processed yet
 * and saves its answer as proposals.
 *
 * The model takes seconds, so it is asked without a lock. Meanwhile the engineer may process
 * the same messages, so under the lock their status is read again.
 */
final readonly class ExtractProposals
{
    public function __construct(
        private RequestBuilder $requests,
        private LanguageModel $model,
        private AnswerParser $parser,
        private EstimateTransaction $transaction,
        private ChatMessageRepository $messages,
        private ProposalRepository $proposals,
        private ExtractionRunRepository $runs,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(int $runId): ExtractionResult
    {
        $estimateId = $this->runs->estimateIdOf($runId);
        $this->transaction->run($estimateId, fn () => $this->runs->get($runId)->start($this->model->name(), $this->clock->now()));

        // Entities read earlier may be stale, and Doctrine would not read them again.
        $this->entityManager->clear();
        $request = $this->requests->build($estimateId);
        if (null === $request) {
            // The engineer has processed everything before the run was started.
            $this->transaction->run($estimateId, fn () => $this->runs->get($runId)->finish(ExtractionRunStatus::Ok, null, null, $this->clock->now()));

            return new ExtractionResult($runId, ExtractionRunStatus::Ok, null, 0, [], 0, 0);
        }
        $notSent = max(0, $this->messages->countToExtract($estimateId) - \count($request->messages));

        $raw = $answer = $error = null;
        try {
            $raw = $this->model->ask($request);
            $answer = $this->parser->parse($raw, $request);
        } catch (ModelUnavailable|UnreadableAnswer $failure) {
            $error = StorableText::of($failure->getMessage());
        }

        return $this->transaction->run(
            $estimateId,
            fn () => $this->save($this->runs->get($runId), $request, $raw, $answer, $error, $notSent),
        );
    }

    /**
     * @param ParsedAnswer|null $answer null together with an error for the whole run
     */
    private function save(ExtractionRun $run, ExtractionRequest $request, ?string $raw, ?ParsedAnswer $answer, ?string $error, int $notSent): ExtractionResult
    {
        $storedRaw = null === $raw ? null : StorableText::of($raw);

        $messages = $this->messages->byIds(array_column($request->messages, 'message'));
        $saved = $failures = [];
        $skipped = 0;
        foreach (array_column($request->messages, 'message') as $id) {
            $message = $messages[$id];
            if (MessageExtractionStatus::Done === $message->extractionStatus) {
                $this->runs->addMessage(new ExtractionRunMessage($run, $message, MessageOutcome::Skipped));
                ++$skipped;
                continue;
            }

            try {
                $saved[$id] = $this->proposalsOf($message, $run, $answer, $error, $messages, $saved);
            } catch (InvalidProposal $invalid) {
                $message->fail();
                $this->runs->addMessage(new ExtractionRunMessage($run, $message, MessageOutcome::Failed, $invalid->getMessage()));
                $failures[] = new MessageFailure($message->chat, $message->externalId, $invalid->getMessage());
                continue;
            }
            foreach ($saved[$id] as $proposal) {
                $this->proposals->add($proposal);
            }
            $message->finish(MessageProcessor::Model);
            $this->runs->addMessage(new ExtractionRunMessage($run, $message, MessageOutcome::Saved));
        }

        $run->finish(
            match (true) {
                null === $raw => ExtractionRunStatus::Failed,
                null === $answer => ExtractionRunStatus::Invalid,
                [] === $failures => ExtractionRunStatus::Ok,
                [] === $saved => ExtractionRunStatus::Invalid,
                default => ExtractionRunStatus::Partial,
            },
            self::remarks($error, $raw !== $storedRaw, $answer),
            $storedRaw,
            $this->clock->now(),
        );
        $this->entityManager->flush();

        return new ExtractionResult((int) $run->id, $run->status, $run->error, \count($saved), $failures, $skipped, $notSent);
    }

    /**
     * Builds all proposals of the message or none: the caller saves them only when every one is valid.
     *
     * @param array<int, ChatMessage>              $messages
     * @param array<int, non-empty-list<Proposal>> $saved    from this answer
     *
     * @return non-empty-list<Proposal>
     */
    private function proposalsOf(ChatMessage $message, ExtractionRun $run, ?ParsedAnswer $answer, ?string $error, array $messages, array $saved): array
    {
        $id = (int) $message->id;
        if (null === $answer) {
            throw new InvalidProposal((string) $error);
        }
        if (!isset($answer->proposals[$id])) {
            throw new InvalidProposal($answer->errors[$id]);
        }

        return array_map(
            function (ParsedProposal $parsed) use ($message, $run, $messages, $saved): Proposal {
                $related = null === $parsed->related ? null : self::target($this->named($parsed->related, $messages, $saved), $parsed->kind);

                return $this->proposal($message, $run, $parsed, $related);
            },
            $answer->proposals[$id],
        );
    }

    private function proposal(ChatMessage $message, ExtractionRun $run, ParsedProposal $parsed, ?Proposal $related): Proposal
    {
        // Volume cannot be zero, so the engineer decides what to do with the original.
        if (null !== $related && ProposalKind::Correction === $parsed->kind && 0 === $parsed->qty?->compare(0)) {
            return new Proposal(
                $message,
                $run,
                ProposalKind::Question,
                $this->clock->now(),
                description: \sprintf(
                    'Це повідомлення виправляє на 0 роботу з %s (%s). Якщо її не було, відхиліть усі пропозиції щодо неї, починаючи з першої. Якщо її вже прийнято як додаткову роботу, запишіть це в примітці до неї.',
                    $related->chatMessage->externalId,
                    $related->summary(),
                ),
                reason: $parsed->reason,
                relatedProposal: $related,
            );
        }

        return new Proposal(
            $message,
            $run,
            $parsed->kind,
            $this->clock->now(),
            $message->estimate->lines->findFirst(static fn (int $key, EstimateLine $line) => $line->lineNo === $parsed->lineNo),
            $parsed->qty,
            $parsed->unit,
            $parsed->approximate,
            $parsed->description,
            $parsed->reason,
            $related,
        );
    }

    /**
     * @param array<int, ChatMessage>              $messages
     * @param array<int, non-empty-list<Proposal>> $saved
     */
    private function named(ProposalKey $key, array $messages, array $saved): Proposal
    {
        if (null !== $key->savedId) {
            return $this->proposals->get($key->savedId);
        }

        $name = $messages[$key->message]->externalId;
        if (!isset($saved[$key->message])) {
            throw new InvalidProposal(\sprintf('Є посилання на повідомлення %s, але його результат у цьому розборі не збережено.', $name));
        }

        return $saved[$key->message][$key->position - 1]
            ?? throw new InvalidProposal(\sprintf('Є посилання на пропозицію %d з повідомлення %s, але такої немає.', $key->position, $name));
    }

    /**
     * A correction stays on the proposal that the model named: whether a duplicate or another correction
     * has its own volume is decided later, so ConfirmProposal looks at it and not the extraction.
     */
    private static function target(Proposal $named, ProposalKind $kind): Proposal
    {
        if (ProposalKind::None === $named->kind) {
            throw new InvalidProposal(\sprintf('Є посилання на повідомлення %s, у якому робіт немає.', $named->chatMessage->externalId));
        }

        // A saved duplicate never refers to another duplicate, so one step is enough.
        return ProposalKind::Duplicate === $kind && ProposalKind::Duplicate === $named->kind ? $named->relatedProposal ?? $named : $named;
    }

    private static function remarks(?string $error, bool $bytesReplaced, ?ParsedAnswer $answer): ?string
    {
        $remarks = null === $error ? [] : [$error];
        if ($bytesReplaced) {
            $remarks[] = 'Байти, які не можна зберегти, записано у відповіді як \xNN.';
        }
        if (null !== $answer && 0 < $answer->unknown) {
            $remarks[] = \sprintf('Результати для невідомих повідомлень пропущено: %d.', $answer->unknown);
        }

        return [] === $remarks ? null : implode(' ', $remarks);
    }
}
