<?php

declare(strict_types=1);

namespace App\Shared\Domain\ValueObject;

final readonly class Ulid implements UlidInterface
{
    public function __construct(private string $uid)
    {
    }

    public function __toString(): string
    {
        return $this->uid;
    }
}
