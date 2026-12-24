<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\DoctrineType;

use DateTime;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateTimeTzType;

/**
 * Keeps milliseconds, which the API returned before the move to PostgreSQL,
 * and always writes and reads UTC. PHP accepts offsets that PostgreSQL refuses.
 */
final class MillisecondDateTimeTzType extends DateTimeTzType
{
    private const DATABASE_FORMAT = 'Y-m-d H:i:s.vP';

    /**
     * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint
     */
    public function getSQLDeclaration(mixed $column, AbstractPlatform $platform): string
    {
        return 'TIMESTAMP(3) WITH TIME ZONE';
    }

    public function convertToDatabaseValue(
        mixed $value,
        AbstractPlatform $platform
    ): ?string {
        if ($value instanceof DateTime) {
            return (clone $value)
                ->setTimezone(timezone_open('UTC'))
                ->format(self::DATABASE_FORMAT);
        }

        return parent::convertToDatabaseValue($value, $platform);
    }

    public function convertToPHPValue(
        mixed $value,
        AbstractPlatform $platform
    ): ?DateTime {
        $date = is_string($value) ? date_create($value) : false;

        if ($date === false) {
            return parent::convertToPHPValue($value, $platform);
        }

        return $date->setTimezone(timezone_open('UTC'));
    }
}
