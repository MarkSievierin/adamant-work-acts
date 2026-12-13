<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Http\Constraint\LimitedText;

final readonly class EditNoteRequest
{
    /**
     * @param string|null $note null deletes the note, so the field itself is required
     */
    public function __construct(
        #[LimitedText(LimitedText::DESCRIPTION)]
        public ?string $note,
    ) {
    }
}
