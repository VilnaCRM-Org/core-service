<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use App\Shared\Domain\ValueObject\Ulid;
use App\Shared\Infrastructure\DoctrineType\UlidDbalType;
use App\Shared\Infrastructure\Filter\Lte;

final class LteTest extends QueryBuilderTestCase
{
    public function testApply(): void
    {
        $ulid = '01JKX8XGHVDZ46MWYMZT94YER4';

        (new Lte())->apply($this->queryBuilder, 'o.ulid', 'bound', new Ulid($ulid));

        $this->assertQuery(
            'WHERE o.ulid <= :bound',
            ['bound' => $ulid],
            UlidDbalType::NAME
        );
    }
}
