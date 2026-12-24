<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;

/**
 * Finds nothing for an id that is not written as a canonical ULID.
 *
 * PostgreSQL compares uuid values, not text, so without this check a lower-case
 * id would be a second address for the same resource.
 *
 * @psalm-suppress UnusedClass Wired through the API Platform extension tag.
 */
final readonly class CanonicalUlidItemExtension implements QueryItemExtensionInterface
{
    private const CANONICAL_ULID = '/\A[0-7][0-9A-HJKMNP-TV-Z]{25}\z/';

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
        if (preg_grep(self::CANONICAL_ULID, $identifiers, PREG_GREP_INVERT) !== []) {
            $queryBuilder->andWhere('1 = 0');
        }
    }
}
