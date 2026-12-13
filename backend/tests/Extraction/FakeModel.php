<?php

declare(strict_types=1);

namespace App\Tests\Extraction;

use App\Extraction\ExtractionRequest;
use App\Extraction\LanguageModel;
use App\Extraction\ModelUnavailable;

/**
 * Gives the prepared answers one by one. A closure runs while the system waits for the model.
 */
final class FakeModel implements LanguageModel
{
    /** @var list<ExtractionRequest> */
    public array $requests = [];

    /** @var list<string|ModelUnavailable|\Closure(ExtractionRequest): string> */
    private array $answers = [];

    /**
     * @param string|ModelUnavailable|\Closure(ExtractionRequest): string $answer
     */
    public function willAnswer(string|ModelUnavailable|\Closure $answer): void
    {
        $this->answers[] = $answer;
    }

    public function name(): string
    {
        return 'fake';
    }

    public function ask(ExtractionRequest $request): string
    {
        $this->requests[] = $request;
        $answer = array_shift($this->answers) ?? throw new \LogicException('The model was asked, but the test has no answer for it.');
        if ($answer instanceof \Closure) {
            $answer = $answer($request);
        }

        return $answer instanceof ModelUnavailable ? throw $answer : $answer;
    }
}
