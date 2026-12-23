<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\DoctrineType\UlidDbalType;
use Doctrine\ORM\QueryBuilder;

final class Gte implements OperatorStrategyInterface
{
    public function apply(
        QueryBuilder $queryBuilder,
        string $field,
        string $parameter,
        Ulid ...$bounds
    ): void {
        $queryBuilder
            ->andWhere(sprintf('%s >= :%s', $field, $parameter))
            ->setParameter($parameter, $bounds[0], UlidDbalType::NAME);
    }
}
