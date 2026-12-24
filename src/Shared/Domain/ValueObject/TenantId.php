<?php

declare(strict_types=1);

namespace App\Shared\Domain\ValueObject;

use App\Shared\Domain\Exception\InvalidTenantIdException;

/**
 * Identifies the tenant that owns a row. It is always a canonical ULID.
 */
final readonly class TenantId implements UlidInterface
{
    private const CANONICAL_ULID = '/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/';

    public function __construct(private string $value)
    {
        if (preg_match(self::CANONICAL_ULID, $value) !== 1) {
            throw new InvalidTenantIdException();
        }
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
