<?php

declare(strict_types=1);

namespace App\Import;

use App\Rule\RuleCode;
use App\Rule\RuleViolation;

/**
 * Reads the format of `povidomlennya.json`.
 *
 * Everything that the database would refuse is refused here, before anything is saved:
 * the engineer has to see which message is wrong.
 */
final readonly class ChatExportParser
{
    private const int CHAT_LENGTH = 255;
    private const int ID_LENGTH = 64;
    private const int AUTHOR_LENGTH = 64;

    /** The offset is required: without it the moment would depend on the server. */
    private const string TIME_PATTERN = '/^([12]\d{3}-\d\d-\d\dT\d\d:\d\d:\d\d)(?:\.\d+)?(Z|[+-](?:0\d|1[0-4]):[0-5]\d)$/D';

    /**
     * @return non-empty-list<ChatExportMessage>
     */
    public function parse(string $json): array
    {
        // Some Windows programs put this invisible mark at the beginning of a file.
        $json = str_starts_with($json, "\u{FEFF}") ? substr($json, 3) : $json;
        try {
            $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new RuleViolation(RuleCode::InvalidFile, 'Файл не вдалося прочитати: це не JSON.');
        }
        if (!\is_array($data) || !array_is_list($data) || [] === $data) {
            throw new RuleViolation(RuleCode::InvalidFile, 'Це не експорт чату: у файлі немає списку повідомлень.');
        }

        $messages = [];
        foreach ($data as $index => $row) {
            $messages[] = $this->message($index + 1, $row);
        }

        return $messages;
    }

    private function message(int $number, mixed $row): ChatExportMessage
    {
        if (!\is_array($row)) {
            throw self::invalid($number, null, 'має бути об’єктом');
        }

        $text = $row['text'] ?? null;
        if (null !== $text && (!\is_string($text) || str_contains($text, "\0"))) {
            throw self::invalid($number, 'text', 'має бути текстом');
        }

        $attachments = $row['attachments'] ?? [];
        if (!\is_array($attachments) || !array_is_list($attachments)) {
            throw self::invalid($number, 'attachments', 'має бути списком назв');
        }
        foreach ($attachments as $attachment) {
            if (!\is_string($attachment) || str_contains($attachment, "\0")) {
                throw self::invalid($number, 'attachments', 'має бути списком назв');
            }
        }

        return new ChatExportMessage(
            self::required($number, $row, 'chat', self::CHAT_LENGTH),
            self::required($number, $row, 'id', self::ID_LENGTH),
            self::required($number, $row, 'author', self::AUTHOR_LENGTH),
            self::time($number, $row, 'sent_at'),
            $text,
            self::forwardedFrom($number, $row['forwarded_from'] ?? null),
            $attachments,
        );
    }

    /**
     * @return array{author: string, sent_at: string}|null
     */
    private static function forwardedFrom(int $number, mixed $source): ?array
    {
        if (null === $source) {
            return null;
        }
        if (!\is_array($source)) {
            throw self::invalid($number, 'forwarded_from', 'має бути об’єктом');
        }

        return [
            'author' => self::required($number, $source, 'author', self::AUTHOR_LENGTH, 'forwarded_from.'),
            'sent_at' => self::time($number, $source, 'sent_at', 'forwarded_from.')->format(\DATE_ATOM),
        ];
    }

    /**
     * @param array<mixed> $row
     */
    private static function required(int $number, array $row, string $field, int $maxLength, string $parent = ''): string
    {
        $value = $row[$field] ?? null;
        if (null === $value || '' === $value) {
            throw self::invalid($number, $parent.$field, 'не заповнено');
        }
        if (!\is_string($value) || str_contains($value, "\0")) {
            throw self::invalid($number, $parent.$field, 'має бути текстом');
        }
        if (mb_strlen($value) > $maxLength) {
            throw self::invalid($number, $parent.$field, \sprintf('довше за %d символів', $maxLength));
        }

        return $value;
    }

    /**
     * Without fractions of a second: the database does not keep them,
     * so the same message would differ from its saved copy.
     *
     * @param array<mixed> $row
     */
    private static function time(int $number, array $row, string $field, string $parent = ''): \DateTimeImmutable
    {
        $value = self::required($number, $row, $field, 64, $parent);
        if (1 === preg_match(self::TIME_PATTERN, $value, $parts)) {
            $time = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $parts[1].$parts[2]);
            // PHP turns February 31 into March 3.
            if (false !== $time && $time->format('Y-m-d\TH:i:s') === $parts[1]) {
                return $time;
            }
        }

        throw self::invalid($number, $parent.$field, 'має бути часом із поясом, наприклад 2026-12-01T18:10:00+02:00');
    }

    private static function invalid(int $number, ?string $field, string $problem): RuleViolation
    {
        return new RuleViolation(
            RuleCode::InvalidFile,
            null === $field ? \sprintf('Повідомлення %d: %s.', $number, $problem) : \sprintf('Повідомлення %d: поле "%s" %s.', $number, $field, $problem),
            ['message_number' => $number, 'field' => $field ?? ''],
        );
    }
}
