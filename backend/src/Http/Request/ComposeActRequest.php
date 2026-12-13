<?php

declare(strict_types=1);

namespace App\Http\Request;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ComposeActRequest
{
    private const string DATE = 'має бути датою, наприклад 2026-12-07';

    /**
     * @param list<ActLineRequest> $lines in the order of the document
     */
    public function __construct(
        #[SerializedName('date_from')]
        #[Assert\NotBlank(message: self::DATE)]
        #[Assert\Date(message: self::DATE)]
        public string $dateFrom,
        #[SerializedName('date_to')]
        #[Assert\NotBlank(message: self::DATE)]
        #[Assert\Date(message: self::DATE)]
        public string $dateTo,
        #[Assert\Valid]
        public array $lines,
    ) {
    }
}
