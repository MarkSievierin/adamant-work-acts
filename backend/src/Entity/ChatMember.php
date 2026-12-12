<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Who a message author is. Messages keep the author as plain text,
 * because a chat export may contain people who are not listed here.
 */
#[ORM\Entity]
final class ChatMember
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 64)]
        public private(set) string $code,
        #[ORM\Column(length: 255)]
        public private(set) string $name,
        #[ORM\Column(length: 255)]
        public private(set) string $role,
    ) {
    }

    public function update(string $name, string $role): void
    {
        $this->name = $name;
        $this->role = $role;
    }
}
