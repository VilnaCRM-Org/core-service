<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * PHP understands dates that PostgreSQL refuses. Such a limit still works: every
 * customer is after a very early date and before a very late one.
 */
final class CustomerDateRangeTest extends BaseApiCase
{
    /**
     * @dataProvider limits
     */
    public function testAnExtremeDateIsNotAnError(string $date, string $side): void
    {
        $this->createEntity(
            '/api/customers',
            $this->getCustomerPayloadWithClient(self::createClient())
        );

        foreach (['createdAt', 'updatedAt'] as $field) {
            foreach (['before', 'strictly_before', 'after', 'strictly_after'] as $operator) {
                $expected = str_ends_with($operator, $side) ? 1 : 0;

                self::assertSame($expected, $this->restTotal($field, $operator, $date));
                self::assertSame($expected, $this->graphQlTotal($field, $operator, $date));
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function limits(): iterable
    {
        yield 'zero date' => ['0000-00-00', 'after'];
        yield 'negative year' => ['-9999-01-01', 'after'];
        yield 'year with six digits' => ['+300000-01-01', 'before'];
        yield 'very late timestamp' => ['@99999999999999', 'before'];
        yield 'offset above 15 hours' => ['2020-01-01T00:00:00+16:00', 'after'];
        yield 'offset below -15 hours' => ['2020-01-01T00:00:00-23:59', 'after'];
    }

    private function restTotal(string $field, string $operator, string $date): int
    {
        $response = self::createClient()->request(
            'GET',
            sprintf('/api/customers?%s[%s]=%s', $field, $operator, rawurlencode($date))
        );

        return $response->toArray()['totalItems'];
    }

    private function graphQlTotal(string $field, string $operator, string $date): int
    {
        $response = self::createClient()->request('POST', '/api/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'query' => sprintf(
                    '{ customers(%s: {%s: "%s"}) { totalCount } }',
                    $field,
                    $operator,
                    $date
                ),
            ],
        ]);

        return $response->toArray()['data']['customers']['totalCount'];
    }
}
