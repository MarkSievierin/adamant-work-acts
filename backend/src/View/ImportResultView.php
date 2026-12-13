<?php

declare(strict_types=1);

namespace App\View;

use App\Application\Chat\CountedForward;
use App\Application\Chat\ImportResult;
use App\Application\Chat\MessageConflict;
use App\Number\Decimal;

final class ImportResultView
{
    /**
     * @return array<string, mixed>
     */
    public static function show(ImportResult $result): array
    {
        return [
            'new' => $result->new,
            'skipped' => $result->skipped,
            'forwards' => $result->forwards,
            'forwards_without_original' => $result->forwardsWithoutOriginal,
            'conflicts' => array_map(static fn (MessageConflict $conflict) => [
                'chat' => $conflict->received->chat,
                'external_id' => $conflict->received->externalId,
                'stored' => self::content($conflict->storedAuthor, $conflict->storedSentAt, $conflict->storedText, $conflict->storedForwardedFrom),
                'received' => self::content($conflict->received->author, $conflict->received->sentAt, $conflict->received->text, $conflict->received->forwardedFrom),
            ], $result->conflicts),
            'counted_forwards' => array_map(static fn (CountedForward $counted) => [
                'original' => $counted->original,
                'forward' => $counted->forward,
                'line_no' => $counted->lineNo,
                'qty' => Decimal::format($counted->qty),
                'unit' => $counted->unit,
            ], $result->countedForwards),
        ];
    }

    /**
     * @param array{author: string, sent_at: string}|null $forwardedFrom
     *
     * @return array<string, mixed>
     */
    private static function content(string $author, \DateTimeImmutable $sentAt, ?string $text, ?array $forwardedFrom): array
    {
        return ['author' => $author, 'sent_at' => Format::time($sentAt), 'text' => $text, 'forwarded_from' => Format::source($forwardedFrom)];
    }
}
