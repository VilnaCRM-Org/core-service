<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;

/**
 * Searches for the text exactly as the client typed it.
 *
 * The API Platform filter passes "%" and "_" on as LIKE wildcards, and
 * PostgreSQL refuses text with a NUL byte. This wrapper escapes the wildcards
 * and answers text that cannot be stored with an empty result.
 */
final readonly class TextSearchFilter implements FilterInterface
{
    private const LIKE_SPECIAL_CHARACTERS = '\\%_';

    public function __construct(
        private FilterInterface $inner,
        private bool $escapeWildcards
    ) {
    }

    /**
     * @param array<string, array|string|int|float|bool|null> $context
     */
    public function apply(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = []
    ): void {
        $filters = $context['filters'] ?? [];

        foreach ($this->searchedParameters($resourceClass, $filters) as $parameter) {
            $values = (array) $filters[$parameter];
            $storable = array_filter($values, $this->isStorable(...));

            if ($values !== [] && $storable === []) {
                $queryBuilder->andWhere('1 = 0');
            }

            $filters[$parameter] = array_map($this->literal(...), $storable);
        }

        $this->inner->apply(
            $queryBuilder,
            $queryNameGenerator,
            $resourceClass,
            $operation,
            array_merge($context, ['filters' => $filters])
        );
    }

    /**
     * @return array<string, array<string, array|string|int|float|bool|null>>
     */
    public function getDescription(string $resourceClass): array
    {
        return $this->inner->getDescription($resourceClass);
    }

    /**
     * @param array<string, array|string|int|float|bool|null> $filters
     *
     * @return list<string>
     */
    private function searchedParameters(string $resourceClass, array $filters): array
    {
        return array_keys(array_filter(
            array_intersect_key($filters, $this->getDescription($resourceClass)),
            static fn (array|string|int|float|bool|null $value): bool => $value !== null
        ));
    }

    private function isStorable(array|string|int|float|bool|null $value): bool
    {
        return ! is_string($value)
            || (! str_contains($value, "\0") && mb_check_encoding($value, 'UTF-8'));
    }

    private function literal(
        array|string|int|float|bool|null $value
    ): array|string|int|float|bool|null {
        return $this->escapeWildcards && is_string($value)
            ? addcslashes($value, self::LIKE_SPECIAL_CHARACTERS)
            : $value;
    }
}
