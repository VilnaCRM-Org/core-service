<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * Regression tests of the security issues #335 (page size) and #344 (mutations per request).
 */
final class RequestLimitsTest extends BaseGraphQLCase
{
    private const MAX_PAGE = 30;

    public function testAClientCannotAskForAPageOverTheMaximum(): void
    {
        $client = $this->createSameKernelClient();
        for ($i = 0; $i <= self::MAX_PAGE; ++$i) {
            $this->createCustomerTypeEntityWithClient($client, 'type ' . $i);
        }

        $page = $client->request('GET', '/api/customer_types?itemsPerPage=100000')->toArray();
        $response = $this->graphqlRequestWithClient(
            $client,
            '{ customerTypes(first: 100000) { edges { node { id } } } }'
        );

        self::assertCount(self::MAX_PAGE, $page['member']);
        self::assertCount(
            self::MAX_PAGE,
            $this->getGraphQLDataField($response, 'customerTypes.edges')
        );
    }

    public function testLastAboveTheMaximumIsRefused(): void
    {
        $response = $this->graphqlRequestWithClient(
            $this->createSameKernelClient(),
            '{ customerTypes(last: 31) { edges { node { id } } } }'
        );

        $this->assertGraphQLError($response, 'The argument "last" can be at most 30.');
    }

    public function testARequestWithTooManyMutationsWritesNothing(): void
    {
        $client = $this->createSameKernelClient();

        $response = $this->graphqlRequestWithClient($client, $this->createTypes(6));

        $this->assertGraphQLError($response, 'A request can run at most 5 mutations but has 6.');
        self::assertSame(0, $this->countTypes());
    }

    public function testARequestAtTheMutationLimitRuns(): void
    {
        $client = $this->createSameKernelClient();

        $response = $this->graphqlRequestWithClient($client, $this->createTypes(5));

        $this->assertGraphQLSuccess($response);
        self::assertSame(5, $this->countTypes());
    }

    private function createTypes(int $count): string
    {
        $fields = '';
        for ($i = 0; $i < $count; ++$i) {
            $fields .= sprintf(
                ' m%d: createCustomerType(input: {value: "type %d"}) { customerType { id } }',
                $i,
                $i
            );
        }

        return 'mutation {' . $fields . ' }';
    }

    private function countTypes(): int
    {
        return $this->createSameKernelClient()
            ->request('GET', '/api/customer_types')
            ->toArray()['totalItems'];
    }
}
