<?php

declare(strict_types=1);

namespace App\Extraction;

use App\Enum\ProposalKind;
use App\Number\Decimal;
use App\Rule\Quantity;
use BcMath\Number;

/**
 * Checks the answer of the model before anything is saved. The format, which AnswerSchema describes for the model:
 *
 *     {"messages": [{"message": 17, "proposals": [
 *         {"kind": "work", "line": 3, "qty": 40, "unit": "м", "approximate": false, "reason": "..."},
 *         {"kind": "extra", "description": "...", "qty": 4, "unit": "шт"},
 *         {"kind": "question", "description": "...", "qty": 45},
 *         {"kind": "correction", "related": "p123", "qty": 35},
 *         {"kind": "duplicate", "related": "12:1"}
 *     ]}, {"message": 18, "proposals": [{"kind": "none", "reason": "..."}]}]}
 *
 * "related" is described in ProposalKey. It should name the original work and not its duplicate or correction:
 * such a correction is usually refused, and the engineer changes the quantity by hand. One wrong proposal fails its whole message:
 * saving two works of three would hide the third one.
 */
final readonly class AnswerParser
{
    private const int UNIT_LENGTH = 16;

    /**
     * @throws UnreadableAnswer
     */
    public function parse(string $answer, ExtractionRequest $request): ParsedAnswer
    {
        try {
            $data = json_decode($answer, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UnreadableAnswer('Відповідь моделі не вдалося прочитати: це не JSON, або її обрізано.');
        }
        $results = \is_array($data) ? $data['messages'] ?? null : null;
        if (!\is_array($results) || !array_is_list($results)) {
            throw new UnreadableAnswer('У відповіді моделі немає списку повідомлень.');
        }

        $requested = array_column($request->messages, 'message');
        $byMessage = [];
        $unknown = 0;
        foreach ($results as $result) {
            $message = \is_array($result) ? $result['message'] ?? null : null;
            if (\is_int($message) && \in_array($message, $requested, true)) {
                $byMessage[$message][] = $result['proposals'] ?? null;
            } else {
                ++$unknown;
            }
        }

        $proposals = $errors = [];
        foreach ($requested as $index => $message) {
            try {
                $proposals[$message] = self::proposals($byMessage[$message] ?? [], $request, \array_slice($requested, 0, $index));
            } catch (InvalidProposal $error) {
                $errors[$message] = $error->getMessage();
            }
        }

        return new ParsedAnswer($proposals, $errors, $unknown);
    }

    /**
     * @param list<mixed> $results what the answer says about one message
     * @param list<int>   $earlier messages of the request that a reference can name
     *
     * @return non-empty-list<ParsedProposal>
     */
    private static function proposals(array $results, ExtractionRequest $request, array $earlier): array
    {
        if ([] === $results) {
            throw new InvalidProposal('У відповіді моделі немає результату для цього повідомлення.');
        }
        if (1 < \count($results)) {
            throw new InvalidProposal('У відповіді моделі кілька результатів для цього повідомлення.');
        }
        $rows = $results[0];
        if (!\is_array($rows) || !array_is_list($rows) || [] === $rows) {
            throw new InvalidProposal('У відповіді моделі немає списку пропозицій для цього повідомлення.');
        }

        $proposals = [];
        foreach ($rows as $index => $row) {
            try {
                $proposal = self::proposal($row, $request, $earlier);
                if (ProposalKind::None === $proposal->kind && 1 < \count($rows)) {
                    throw new InvalidProposal('позначка «робіт немає» разом з іншими пропозиціями');
                }
            } catch (InvalidProposal $error) {
                throw new InvalidProposal(\sprintf('Пропозиція %d: %s.', $index + 1, $error->getMessage()));
            }
            $proposals[] = $proposal;
        }

        return $proposals;
    }

    /**
     * @param list<int> $earlier
     */
    private static function proposal(mixed $row, ExtractionRequest $request, array $earlier): ParsedProposal
    {
        if (!\is_array($row)) {
            throw new InvalidProposal('це не об’єкт');
        }
        $kind = $row['kind'] ?? null;
        $kind = \is_string($kind) ? ProposalKind::tryFrom($kind) : null;
        if (null === $kind) {
            throw new InvalidProposal('невідомий тип');
        }

        $proposal = new ParsedProposal(
            $kind,
            self::line($row['line'] ?? null, $request),
            self::quantity($row['qty'] ?? null, $kind),
            self::text($row['unit'] ?? null, 'одиниця виміру', self::UNIT_LENGTH),
            self::approximate($row['approximate'] ?? false),
            self::text($row['description'] ?? null, 'опис'),
            self::text($row['reason'] ?? null, 'пояснення'),
            self::related($row['related'] ?? null, $request, $earlier),
        );
        self::assertComplete($proposal);

        return $proposal;
    }

    private static function assertComplete(ParsedProposal $proposal): void
    {
        $kind = $proposal->kind;
        if (ProposalKind::None === $kind && (null !== $proposal->lineNo || null !== $proposal->qty)) {
            throw new InvalidProposal('позначка «робіт немає» має рядок або кількість');
        }
        if (ProposalKind::None === $kind && null === $proposal->reason) {
            throw new InvalidProposal('немає пояснення, чому робіт немає');
        }
        if (ProposalKind::Work === $kind && null === $proposal->lineNo) {
            throw new InvalidProposal('не вказано рядок кошторису');
        }
        if (ProposalKind::Extra === $kind && null !== $proposal->lineNo) {
            throw new InvalidProposal('додаткова робота не може мати рядок кошторису');
        }
        if (\in_array($kind, [ProposalKind::Work, ProposalKind::Correction], true) && null === $proposal->qty) {
            throw new InvalidProposal('не вказано кількість');
        }
        if (\in_array($kind, [ProposalKind::Extra, ProposalKind::Question], true) && null === $proposal->description) {
            throw new InvalidProposal('порожній опис роботи або текст запитання');
        }
        // A work that names another one may be a correction: counting both would double the volume.
        if (\in_array($kind, [ProposalKind::Correction, ProposalKind::Duplicate], true) !== (null !== $proposal->related)) {
            throw new InvalidProposal('посилання на іншу пропозицію потрібне для виправлення й дубля, і тільки для них');
        }
    }

    private static function line(mixed $value, ExtractionRequest $request): ?int
    {
        if (null === $value) {
            return null;
        }
        if (!\is_int($value)) {
            throw new InvalidProposal('рядок кошторису має бути цілим числом');
        }
        if (!\in_array($value, array_column($request->lines, 'line'), true)) {
            throw new InvalidProposal(\sprintf('у кошторисі немає рядка %d', $value));
        }

        return $value;
    }

    private static function quantity(mixed $value, ProposalKind $kind): ?Number
    {
        if (null === $value) {
            return null;
        }
        if (!\is_int($value) && !\is_float($value) && !\is_string($value)) {
            throw new InvalidProposal('кількість має бути числом');
        }
        try {
            $qty = Decimal::parse($value, Decimal::QTY_SCALE);
        } catch (\UnexpectedValueException) {
            throw new InvalidProposal('кількість має бути числом, не більше трьох знаків після коми');
        }
        // A correction to zero means that the work was not done. It becomes a question later.
        if ($qty < 0 || (0 === $qty->compare(0) && ProposalKind::Correction !== $kind)) {
            throw new InvalidProposal('кількість має бути більшою за нуль');
        }
        if ($qty >= Quantity::limit()) {
            throw new InvalidProposal('кількість завелика');
        }

        return $qty;
    }

    private static function approximate(mixed $value): bool
    {
        return \is_bool($value) ? $value : throw new InvalidProposal('позначка «приблизно» має бути true або false');
    }

    private static function text(mixed $value, string $name, ?int $maxLength = null): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!\is_string($value) || str_contains($value, "\0")) {
            throw new InvalidProposal(\sprintf('поле «%s» має бути текстом', $name));
        }
        $value = mb_trim($value);
        if (null !== $maxLength && mb_strlen($value) > $maxLength) {
            throw new InvalidProposal(\sprintf('поле «%s» довше за %d символів', $name, $maxLength));
        }

        // Spaces and formatting characters alone would look like an empty text on the screen.
        return 1 === preg_match('/[^\p{Z}\p{Cc}\p{Cf}]/u', $value) ? $value : null;
    }

    /**
     * Only an earlier message can be named: two duplicates of each other could never be decided.
     *
     * @param list<int> $earlier
     */
    private static function related(mixed $value, ExtractionRequest $request, array $earlier): ?ProposalKey
    {
        if (null === $value) {
            return null;
        }
        $key = \is_string($value) ? ProposalKey::parse($value) : null;
        if (null !== $key?->savedId) {
            foreach ($request->context as $message) {
                if (\in_array($value, array_column($message->proposals, 'key'), true)) {
                    return $key;
                }
            }
        } elseif (null !== $key && \in_array($key->message, $earlier, true)) {
            return $key;
        }

        throw new InvalidProposal('посилання на невідому пропозицію');
    }
}
