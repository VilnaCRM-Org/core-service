<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;

/**
 * Ends every collection order with the ULID, so pages never overlap.
 *
 * The ULID takes the direction of the last requested order: one index then
 * serves both directions, because PostgreSQL can read it backwards.
 *
 * @psalm-suppress UnusedClass Wired through the API Platform extension tag.
 */
final readonly class StableOrderExtension implements QueryCollectionExtensionInterface
{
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
        $queryBuilder->addOrderBy(
            sprintf('%s.ulid', $queryBuilder->getRootAliases()[0]),
            $this->lastDirection($queryBuilder)
        );
    }

    private function lastDirection(QueryBuilder $queryBuilder): string
    {
        $orders = $queryBuilder->getDQLPart('orderBy');

        return str_ends_with((string) end($orders), ' DESC') ? 'DESC' : 'ASC';
    }
}
