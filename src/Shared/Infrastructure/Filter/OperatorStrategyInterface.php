<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use App\Shared\Domain\ValueObject\Ulid;
use Doctrine\ORM\QueryBuilder;

interface OperatorStrategyInterface
{
    public function apply(
        QueryBuilder $queryBuilder,
        string $field,
        string $parameter,
        Ulid ...$bounds
    ): void;
}
