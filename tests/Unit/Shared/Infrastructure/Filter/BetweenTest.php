<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\DoctrineType\UlidDbalType;
use App\Shared\Infrastructure\Filter\Between;

final class BetweenTest extends QueryBuilderTestCase
{
    public function testApply(): void
    {
        $min = '01JKX8XGHVDZ46MWYMZT94YER4';
        $max = '01JKX8XGHVDZ46MWYMZT94YER5';

        (new Between())->apply(
            $this->queryBuilder,
            'o.ulid',
            'bound',
            new Ulid($min),
            new Ulid($max)
        );

        $this->assertQuery(
            'WHERE o.ulid BETWEEN :bound_min AND :bound_max',
            ['bound_min' => $min, 'bound_max' => $max],
            UlidDbalType::NAME
        );
    }
}
