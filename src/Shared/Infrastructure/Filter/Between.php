<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\DoctrineType\UlidDbalType;
use Doctrine\ORM\QueryBuilder;

final class Between implements OperatorStrategyInterface
{
    public function apply(
        QueryBuilder $queryBuilder,
        string $field,
        string $parameter,
        Ulid ...$bounds
    ): void {
        $queryBuilder
            ->andWhere(sprintf(
                '%1$s BETWEEN :%2$s_min AND :%2$s_max',
                $field,
                $parameter
            ))
            ->setParameter($parameter . '_min', $bounds[0], UlidDbalType::NAME)
            ->setParameter($parameter . '_max', $bounds[1], UlidDbalType::NAME);
    }
}
