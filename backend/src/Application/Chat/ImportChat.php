<?php

declare(strict_types=1);

namespace App\Application\Chat;

use App\Application\EstimateTransaction;
use App\Entity\ChatImport;
use App\Entity\ChatMessage;
use App\Entity\Estimate;
use App\Entity\Proposal;
use App\Enum\MessageProcessor;
use App\Enum\ProposalKind;
use App\Extraction\StorableText;
use App\Import\ChatExportMessage;
use App\Import\ChatExportParser;
use App\Repository\ChatMessageRepository;
use App\Repository\ConfirmedWorkRepository;
use App\Repository\ProposalRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Saves the new messages of a chat export. Any number of imports of the same messages gives the same data.
 */
final readonly class ImportChat
{
    public const string TIME_ZONE = 'Europe/Kyiv';

    public function __construct(
        private ChatExportParser $parser,
        private EstimateTransaction $transaction,
        private ChatMessageRepository $messages,
        private ProposalRepository $proposals,
        private ConfirmedWorkRepository $works,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(int $estimateId, string $filename, string $json): ImportResult
    {
        $received = $this->parser->parse($json);

        return $this->transaction->run($estimateId, fn (Estimate $estimate) => $this->import($estimate, $filename, $received));
    }

    /**
     * @param list<ChatExportMessage> $received
     */
    private function import(Estimate $estimate, string $filename, array $received): ImportResult
    {
        $import = new ChatImport($estimate, mb_substr(StorableText::of($filename), 0, 255), $this->clock->now());
        $this->messages->addImport($import);

        $known = [];
        foreach ($this->messages->ofChats($estimate, array_column($received, 'chat')) as $message) {
            $known[$message->chat][$message->externalId] = $message;
        }

        $new = $skipped = 0;
        $conflicts = [];
        foreach ($received as $data) {
            $stored = $known[$data->chat][$data->externalId] ?? null;
            if (null === $stored) {
                $message = new ChatMessage($estimate, $import, $data->chat, $data->externalId, $data->author, $data->sentAt, $data->text, $data->forwardedFrom, attachments: $data->attachments);
                $this->messages->add($message);
                $known[$data->chat][$data->externalId] = $message;
                ++$new;
            } elseif (self::isSame($stored, $data)) {
                ++$skipped;
            } else {
                $conflicts[] = new MessageConflict($data, $stored->author, $stored->sentAt, $stored->text, $stored->forwardedFrom);
            }
        }

        // The whole file is saved first: an original may come after its forward.
        $this->entityManager->flush();
        [$linked, $lost, $countedForwards] = $this->linkForwards($estimate, $import);

        return new ImportResult($new, $skipped, $linked, $lost, $conflicts, $countedForwards);
    }

    /**
     * Also tries the forwards of earlier imports: their originals may have come now.
     *
     * @return array{int, int, list<CountedForward>} new forwards with an original, new forwards without it, and warnings
     */
    private function linkForwards(Estimate $estimate, ChatImport $import): array
    {
        $linked = $lost = 0;
        $warnings = [];
        foreach ($this->messages->forwardsWithoutOriginal($estimate) as $forward) {
            $originals = $this->messages->originalsOf($forward);
            $isNew = $forward->chatImport === $import;

            if (1 === \count($originals)) {
                $original = $originals[0];
                $forward->linkToOriginal($original);
                $linked += (int) $isNew;
                foreach ($this->works->activeOfMessage($forward) as $work) {
                    $warnings[] = new CountedForward($original->externalId, $forward->externalId, $work->estimateLine->lineNo, $work->qty, $work->estimateLine->unit);
                }
            } elseif ($isNew) {
                $this->proposals->add($this->question($forward));
                ++$lost;
            }

            $forward->finish(MessageProcessor::Import);
        }

        return [$linked, $lost, $warnings];
    }

    private function question(ChatMessage $forward): Proposal
    {
        \assert(null !== $forward->forwardedFrom);
        $sentAt = (new \DateTimeImmutable($forward->forwardedFrom['sent_at']))->setTimezone(new \DateTimeZone(self::TIME_ZONE));

        return new Proposal(
            $forward,
            extractionRun: null,
            kind: ProposalKind::Question,
            createdAt: $this->clock->now(),
            description: \sprintf(
                'Це переслане повідомлення (%s, %s), але оригінал не вдалося визначити. Чи враховано вже цю роботу?',
                $forward->forwardedFrom['author'],
                $sentAt->format('d.m.Y H:i'),
            ),
        );
    }

    /**
     * @param array{author: string, sent_at: string}|null $stored
     * @param array{author: string, sent_at: string}|null $received
     */
    private static function isSameSource(?array $stored, ?array $received): bool
    {
        if (null === $stored || null === $received) {
            return $stored === $received;
        }

        return $stored['author'] === $received['author']
            && (new \DateTimeImmutable($stored['sent_at']))->getTimestamp() === (new \DateTimeImmutable($received['sent_at']))->getTimestamp();
    }

    private static function isSame(ChatMessage $stored, ChatExportMessage $received): bool
    {
        return $stored->text === $received->text
            && $stored->author === $received->author
            // The same moment can be written with different offsets.
            && $stored->sentAt->getTimestamp() === $received->sentAt->getTimestamp()
            && self::isSameSource($stored->forwardedFrom, $received->forwardedFrom);
    }
}
