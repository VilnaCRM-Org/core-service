<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Customer\Domain\Entity\CustomerType;
use App\Core\Customer\Domain\Repository\TypeRepositoryInterface;
use App\Shared\Domain\ValueObject\Ulid;

/**
 * @behaviour-delta The page size used to be unlimited (#335).
 */
final class PageSizeLimitTest extends BaseGraphQLCase
{
    private const int LIMIT = 30;

    protected function setUp(): void
    {
        parent::setUp();

        $types = $this->container->get(TypeRepositoryInterface::class);
        for ($number = 0; $number <= self::LIMIT; $number++) {
            $ulid = new Ulid((string) $this->faker->ulid());
            $types->save(new CustomerType('type ' . $number, $ulid));
        }
    }

    public function testRestReturnsAtMostThirtyItems(): void
    {
        foreach ([self::LIMIT, self::LIMIT + 1, PHP_INT_MAX] as $size) {
            $page = self::createClient()
                ->request('GET', '/api/customer_types?itemsPerPage=' . $size)
                ->toArray();

            self::assertCount(self::LIMIT, $page['member']);
            self::assertSame(self::LIMIT + 1, $page['totalItems']);
        }
    }

    public function testGraphQlReturnsAtMostThirtyItems(): void
    {
        $types = $this->graphqlRequest(
            '{ customerTypes(first: 1000) { totalCount edges { node { id } }
               pageInfo { hasNextPage } } }'
        )['data']['customerTypes'];

        self::assertCount(self::LIMIT, $types['edges']);
        self::assertSame(self::LIMIT + 1, $types['totalCount']);
        self::assertTrue($types['pageInfo']['hasNextPage']);
    }
}
