<?php

declare(strict_types=1);

namespace App\Application\Extraction;

use App\Application\Chat\ImportChat;
use App\Entity\ChatMember;
use App\Entity\ChatMessage;
use App\Entity\EstimateLine;
use App\Entity\Proposal;
use App\Extraction\ExtractionRequest;
use App\Extraction\ProposalKey;
use App\Extraction\RequestedLine;
use App\Extraction\RequestedMember;
use App\Extraction\RequestedMessage;
use App\Extraction\RequestedProposal;
use App\Number\Decimal;
use App\Repository\ChatMemberRepository;
use App\Repository\ChatMessageRepository;
use App\Repository\EstimateRepository;
use App\Repository\ProposalRepository;

/**
 * Reads without a lock: what matters is checked again before the answer is saved.
 */
final readonly class RequestBuilder
{
    /** A long answer would be cut and lost as a whole. */
    private const int MESSAGES = 25;
    private const int CONTEXT = 100;

    public function __construct(
        private EstimateRepository $estimates,
        private ChatMemberRepository $members,
        private ChatMessageRepository $messages,
        private ProposalRepository $proposals,
    ) {
    }

    /**
     * @return ExtractionRequest|null null when there is nothing to extract
     */
    public function build(int $estimateId): ?ExtractionRequest
    {
        $messages = $this->messages->toExtract($estimateId, self::MESSAGES);
        if ([] === $messages) {
            return null;
        }

        // Another run may finish a message between the two queries. It is sent once, as a message to extract.
        $context = array_values(array_filter(
            $this->messages->latestProcessed($estimateId, self::CONTEXT),
            static fn (ChatMessage $message) => !\in_array($message, $messages, true),
        ));
        $proposals = [];
        foreach ($this->proposals->ofMessages($context) as $proposal) {
            $proposals[(int) $proposal->chatMessage->id][] = self::proposal($proposal);
        }

        return new ExtractionRequest(
            array_map(static fn (EstimateLine $line) => new RequestedLine($line->lineNo, $line->name, $line->unit), $this->estimates->linesOf($estimateId)),
            array_map(static fn (ChatMember $member) => new RequestedMember($member->code, $member->name, $member->role), $this->members->all()),
            array_map(static fn (ChatMessage $message) => self::message($message, []), $messages),
            array_map(static fn (ChatMessage $message) => self::message($message, $proposals[(int) $message->id] ?? []), $context),
        );
    }

    /**
     * @param list<RequestedProposal> $proposals
     */
    private static function message(ChatMessage $message, array $proposals): RequestedMessage
    {
        return new RequestedMessage(
            (int) $message->id,
            $message->chat,
            $message->author,
            $message->sentAt->setTimezone(new \DateTimeZone(ImportChat::TIME_ZONE))->format(\DATE_ATOM),
            $message->text,
            $message->attachments,
            $proposals,
        );
    }

    private static function proposal(Proposal $proposal): RequestedProposal
    {
        return new RequestedProposal(
            ProposalKey::ofSaved((int) $proposal->id),
            $proposal->kind,
            $proposal->status,
            $proposal->estimateLine?->lineNo,
            null === $proposal->qty ? null : Decimal::format($proposal->qty),
            $proposal->unit,
            $proposal->description,
            null === $proposal->relatedProposal ? null : ProposalKey::ofSaved((int) $proposal->relatedProposal->id),
        );
    }
}
