<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use DateTimeImmutable;
use Doctrine\ORM\QueryBuilder;

/**
 * Keeps every date limit inside the years that PostgreSQL can read.
 *
 * PHP also understands years below 1 and above 9999, but PostgreSQL refuses
 * them. No stored date is outside this range, so the nearest limit inside it
 * selects the same items.
 */
final readonly class StorableDateFilter implements FilterInterface
{
    private const EARLIEST = '0001-01-02T00:00:00+00:00';
    private const LATEST = '9999-12-30T23:59:59+00:00';

    public function __construct(
        private FilterInterface $inner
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
        $properties = array_column($this->getDescription($resourceClass), 'property', 'property');

        foreach (array_intersect_key($filters, $properties) as $property => $limits) {
            $filters[$property] = is_array($limits)
                ? array_map($this->storable(...), $limits)
                : $limits;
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

    private function storable(
        array|string|int|float|bool|null $limit
    ): array|string|int|float|bool|null {
        return is_string($limit) ? $this->nearestStorable($limit) : $limit;
    }

    private function nearestStorable(string $limit): string
    {
        $date = date_create_immutable($limit);

        return match (true) {
            $date === false => $limit,
            $date < new DateTimeImmutable(self::EARLIEST) => self::EARLIEST,
            $date > new DateTimeImmutable(self::LATEST) => self::LATEST,
            default => $limit,
        };
    }
}
