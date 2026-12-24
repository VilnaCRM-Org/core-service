<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\Shared\Infrastructure\Filter\CanonicalUlidItemExtension;

final class CanonicalUlidItemExtensionTest extends QueryBuilderTestCase
{
    /**
     * @dataProvider identifiers
     */
    public function testFindsOnlyCanonicalUlids(string $identifier, string $condition): void
    {
        (new CanonicalUlidItemExtension())->applyToItem(
            $this->queryBuilder,
            new QueryNameGenerator(),
            'Entity',
            ['ulid' => $identifier]
        );

        $this->assertQuery($condition);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function identifiers(): iterable
    {
        yield 'canonical' => ['01JKX8XGHVDZ46MWYMZT94YER4', ''];
        yield 'lower case' => ['01jkx8xghvdz46mwymzt94yer4', 'WHERE 1 = 0'];
        yield 'uuid' => ['0194fa8e-c23b-6fc8-6a73-d4fe924f3b04', 'WHERE 1 = 0'];
        yield 'trailing new line' => ["01JKX8XGHVDZ46MWYMZT94YER4\n", 'WHERE 1 = 0'];
        yield 'leading text' => ['x01JKX8XGHVDZ46MWYMZT94YER4', 'WHERE 1 = 0'];
        yield 'junk' => ['junk', 'WHERE 1 = 0'];
    }
}
