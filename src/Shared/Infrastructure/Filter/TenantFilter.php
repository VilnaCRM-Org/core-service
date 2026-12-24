<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * The one place that limits SQL to the current tenant.
 *
 * The filter is always enabled. Without a tenant parameter Doctrine throws, so
 * a query can never read the rows of every tenant by accident.
 *
 * @psalm-suppress UnusedClass Registered in config/packages/doctrine.yaml.
 */
final class TenantFilter extends SQLFilter
{
    public const NAME = 'tenant';
    public const PARAMETER = 'tenant_id';

    private const TENANT_FIELD = 'tenantId';

    /**
     * @phpcsSuppress SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint
     *
     * @param string $targetTableAlias
     */
    public function addFilterConstraint(
        ClassMetadata $targetEntity,
        mixed $targetTableAlias
    ): string {
        if (! $targetEntity->hasField(self::TENANT_FIELD)) {
            return '';
        }

        return sprintf(
            '%s.%s = %s',
            $targetTableAlias,
            $targetEntity->getColumnName(self::TENANT_FIELD),
            $this->getParameter(self::PARAMETER)
        );
    }
}
