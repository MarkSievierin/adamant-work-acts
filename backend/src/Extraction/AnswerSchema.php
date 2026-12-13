<?php

declare(strict_types=1);

namespace App\Extraction;

use App\Enum\ProposalKind;

/**
 * The format of AnswerParser as a JSON schema. The service forces the model to follow it, so each kind lists
 * only the fields that it may have. The parser still checks everything: a schema does not know the estimate.
 */
final readonly class AnswerSchema
{
    private const array TEXT = ['type' => 'string'];
    private const array NUMBER = ['type' => 'number'];
    private const array INTEGER = ['type' => 'integer'];
    private const array FLAG = ['type' => 'boolean'];

    /**
     * @return array<string, mixed>
     */
    public static function get(): array
    {
        $optional = static fn (array $type): array => ['anyOf' => [$type, ['type' => 'null']]];
        $optionalQty = ['qty' => $optional(self::NUMBER), 'unit' => $optional(self::TEXT), 'approximate' => self::FLAG];

        return self::object(['messages' => self::list(self::object([
            'message' => self::INTEGER,
            'proposals' => self::list(['anyOf' => [
                self::kind(ProposalKind::Work, ['line' => self::INTEGER, 'qty' => self::NUMBER, 'unit' => self::TEXT, 'approximate' => self::FLAG]),
                self::kind(ProposalKind::Extra, ['description' => self::TEXT] + $optionalQty),
                self::kind(ProposalKind::Question, ['description' => self::TEXT, 'line' => $optional(self::INTEGER)] + $optionalQty),
                self::kind(ProposalKind::Correction, ['related' => self::TEXT, 'qty' => self::NUMBER, 'approximate' => self::FLAG]),
                self::kind(ProposalKind::Duplicate, ['related' => self::TEXT]),
                self::kind(ProposalKind::None, []),
            ]]),
        ]))]);
    }

    /**
     * @param array<string, array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private static function kind(ProposalKind $kind, array $fields): array
    {
        // The reason goes first: the model explains the choice before it makes it.
        return self::object(['reason' => self::TEXT, 'kind' => ['type' => 'string', 'const' => $kind->value]] + $fields);
    }

    /**
     * @param array<string, array<string, mixed>> $properties
     *
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }

    /**
     * @param array<string, mixed> $items
     *
     * @return array<string, mixed>
     */
    private static function list(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }
}
