<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;

/**
 * Makes every API Platform read, REST and GraphQL, resolve the tenant first.
 *
 * It adds no condition of its own: TenantFilter is the only place that does.
 *
 * @psalm-suppress UnusedClass Wired through the API Platform extension tags.
 */
final readonly class TenantQueryExtension implements
    QueryCollectionExtensionInterface,
    QueryItemExtensionInterface
{
    public function __construct(private TenantFilterActivator $activator)
    {
    }

    /**
     * @param array<string, array|string|int|float|bool|null> $context
     */
    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $this->activator->activate($queryBuilder->getEntityManager());
    }

    /**
     * @param array<string, array|string|int|float|bool|null> $identifiers
     * @param array<string, array|string|int|float|bool|null> $context
     */
    public function applyToItem(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        array $identifiers,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $this->activator->activate($queryBuilder->getEntityManager());
    }
}
