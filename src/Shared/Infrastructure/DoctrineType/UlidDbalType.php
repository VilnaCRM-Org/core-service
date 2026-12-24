<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\DoctrineType;

use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\Factory\UlidTransformerFactory;
use App\Shared\Infrastructure\Transformer\UlidTransformer;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\GuidType;

/**
 * Stores a ULID as a native PostgreSQL uuid.
 *
 * The uuid byte order equals the text order of the ULID, so ORDER BY id is the
 * cursor order of the API.
 */
final class UlidDbalType extends GuidType
{
    public const NAME = 'ulid';

    private ?UlidTransformer $transformer = null;

    public function convertToDatabaseValue(
        mixed $value,
        AbstractPlatform $platform
    ): ?string {
        return $this->getTransformer()->toDatabaseValue($value);
    }

    public function convertToPHPValue(
        mixed $value,
        AbstractPlatform $platform
    ): ?Ulid {
        return $this->getTransformer()->toPhpValue($value);
    }

    private function getTransformer(): UlidTransformer
    {
        return $this->transformer ??= (new UlidTransformerFactory())->create();
    }
}
