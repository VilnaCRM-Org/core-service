<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Transformer;

use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\Factory\UlidFactory;
use App\Shared\Infrastructure\Validator\UlidValidator;
use Symfony\Component\Uid\Ulid as SymfonyUlid;

final readonly class UlidTransformer
{
    public function __construct(
        private UlidFactory $ulidFactory,
        private UlidValidator $validator
    ) {
    }

    /**
     * Returns the uuid text of a ULID, or null for a value that is not a ULID.
     */
    public function toDatabaseValue(null|Ulid|string|SymfonyUlid $value): ?string
    {
        if (! $this->validator->isValid($value)) {
            return null;
        }

        return SymfonyUlid::fromString((string) $value)->toRfc4122();
    }

    public function toPhpValue(null|Ulid|string|SymfonyUlid $value): ?Ulid
    {
        if ($value === null || $value instanceof Ulid) {
            return $value;
        }

        return $value instanceof SymfonyUlid
            ? $this->transformFromSymfonyUlid($value)
            : $this->transformFromSymfonyUlid(SymfonyUlid::fromString($value));
    }

    public function transformFromSymfonyUlid(SymfonyUlid $symfonyUlid): Ulid
    {
        return $this->ulidFactory->create((string) $symfonyUlid);
    }
}
