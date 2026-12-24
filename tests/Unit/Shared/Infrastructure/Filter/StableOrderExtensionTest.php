<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\Shared\Infrastructure\Filter\StableOrderExtension;

final class StableOrderExtensionTest extends QueryBuilderTestCase
{
    /**
     * @dataProvider orders
     *
     * @param array<string, string> $requested
     */
    public function testAddsTheUlidAfterTheRequestedOrder(array $requested, string $expected): void
    {
        foreach ($requested as $field => $direction) {
            $this->queryBuilder->addOrderBy($field, $direction);
        }

        (new StableOrderExtension())->applyToCollection(
            $this->queryBuilder,
            new QueryNameGenerator(),
            'Entity'
        );

        $this->assertQuery('ORDER BY ' . $expected);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public function orders(): iterable
    {
        yield 'none' => [[], 'o.ulid ASC'];
        yield 'ascending' => [['o.value' => 'ASC'], 'o.value ASC, o.ulid ASC'];
        yield 'descending' => [['o.value' => 'desc'], 'o.value DESC, o.ulid DESC'];
        yield 'the last one counts' => [
            ['o.value' => 'DESC', 'o.email' => 'ASC'],
            'o.value DESC, o.email ASC, o.ulid ASC',
        ];
    }
}
