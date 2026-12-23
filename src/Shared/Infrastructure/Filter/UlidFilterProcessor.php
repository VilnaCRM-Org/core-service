<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Filter;

use App\Shared\Application\Exception\InvalidUlidFilterException;
use App\Shared\Domain\ValueObject\Ulid;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Ulid as SymfonyUlid;

/**
 * Adds one ULID range condition, or rejects a range that is not valid.
 */
final class UlidFilterProcessor
{
    private const RANGE_OPERATOR = 'between';
    private const RANGE_SEPARATOR = '..';

    public function process(
        QueryBuilder $queryBuilder,
        string $field,
        string $parameter,
        string $operator,
        mixed $rawValue
    ): void {
        $this->strategy($operator)->apply(
            $queryBuilder,
            $field,
            $parameter,
            ...$this->parseBounds($operator, $rawValue)
        );
    }

    /**
     * @return list<Ulid>
     */
    private function parseBounds(string $operator, mixed $rawValue): array
    {
        if (! is_string($rawValue)) {
            throw new InvalidUlidFilterException();
        }

        $bounds = explode(self::RANGE_SEPARATOR, $rawValue);
        $expectedBounds = $operator === self::RANGE_OPERATOR ? 2 : 1;

        if (count($bounds) !== $expectedBounds) {
            throw new InvalidUlidFilterException();
        }

        return array_map($this->parseUlid(...), $bounds);
    }

    private function parseUlid(string $bound): Ulid
    {
        $value = trim($bound);

        if (! SymfonyUlid::isValid($value)) {
            throw new InvalidUlidFilterException();
        }

        return new Ulid($value);
    }

    private function strategy(string $operator): OperatorStrategyInterface
    {
        return match ($operator) {
            self::RANGE_OPERATOR => new Between(),
            'gt' => new Gt(),
            'gte' => new Gte(),
            'lt' => new Lt(),
            'lte' => new Lte(),
            default => throw new InvalidUlidFilterException(),
        };
    }
}
