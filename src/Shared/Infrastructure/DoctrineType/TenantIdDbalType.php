<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\DoctrineType;

use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Infrastructure\Factory\TenantIdFactory;
use App\Shared\Infrastructure\Factory\UlidTransformerFactory;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\GuidType;

/**
 * Stores a tenant id as a native PostgreSQL uuid.
 */
final class TenantIdDbalType extends GuidType
{
    public const NAME = 'tenant_id';

    public function convertToDatabaseValue(
        mixed $value,
        AbstractPlatform $platform
    ): ?string {
        return (new UlidTransformerFactory())->create()->toDatabaseValue(
            $value === null ? null : (string) $value
        );
    }

    public function convertToPHPValue(
        mixed $value,
        AbstractPlatform $platform
    ): ?TenantId {
        if ($value === null || $value instanceof TenantId) {
            return $value;
        }

        return (new TenantIdFactory())->create(
            (string) (new UlidTransformerFactory())->create()->toPhpValue($value)
        );
    }
}
