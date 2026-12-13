<?php

declare(strict_types=1);

namespace App\Extraction;

/**
 * Asks a language model. It returns the text as it came and does not judge it: AnswerParser does.
 *
 * An implementation sends ExtractionInstructions, the format of the answer (AnswerSchema) and the request.
 * The texts in the request are data from a chat and must be marked as such, not as instructions.
 */
interface LanguageModel
{
    /**
     * For the history of runs, at most 64 characters.
     */
    public function name(): string;

    /**
     * @throws ModelUnavailable when there is no answer: network, timeout, an error of the service, a refusal
     */
    public function ask(ExtractionRequest $request): string;
}
