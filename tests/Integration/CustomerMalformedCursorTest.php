<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * A ULID range that cannot be understood is a client error.
 *
 * @behaviour-delta CS-6: before PostgreSQL such a range was ignored, and the
 * client silently got the whole collection instead of its page.
 */
final class CustomerMalformedCursorTest extends BaseApiCase
{
    private const string ULID = '01JKX8XGHVDZ46MWYMZT94YER4';

    /**
     * @dataProvider malformedRanges
     *
     * @group behaviour-delta
     */
    public function testMalformedUlidCursorIsRejected(string $query): void
    {
        foreach (['/api/customers', '/api/customer_types', '/api/customer_statuses'] as $path) {
            $this->createEntity($path, $this->payload($path));

            $response = self::createClient()->request('GET', $path . '?' . $query);

            self::assertSame(400, $response->getStatusCode());
            self::assertStringStartsWith(
                'application/problem+json',
                $response->getHeaders(false)['content-type'][0]
            );
            self::assertStringContainsString(
                '"ulid" filter',
                $response->toArray(false)['detail']
            );
        }
    }

    /**
     * @dataProvider malformedValues
     *
     * @group behaviour-delta
     */
    public function testGraphQlRejectsAMalformedCursor(string $value): void
    {
        $response = self::createClient()->request('POST', '/api/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => ['query' => sprintf('{ customers(ulid: {lt: "%s"}) { totalCount } }', $value)],
        ]);

        self::assertStringContainsString(
            '"ulid" filter',
            $response->toArray(false)['errors'][0]['message']
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public function malformedValues(): iterable
    {
        yield 'text' => ['not-a-ulid'];
        yield 'number' => ['12'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public function malformedRanges(): iterable
    {
        yield 'malformed value' => ['ulid[lt]=not-a-ulid'];
        yield 'number' => ['ulid[lt]=12345'];
        yield 'negative number' => ['ulid[gt]=-29'];
        yield 'empty value' => ['ulid[lt]='];
        yield 'unknown operator' => ['ulid[near]=' . self::ULID];
        yield 'missing operator' => ['ulid=' . self::ULID];
        yield 'between without a range' => ['ulid[between]=' . self::ULID];
        yield 'between with a malformed bound' => ['ulid[between]=' . self::ULID . '..nope'];
        yield 'nested value' => ['ulid[lt][]=' . self::ULID];
    }

    /**
     * @return array<string, string|bool>
     */
    private function payload(string $path): array
    {
        return $path === '/api/customers'
            ? $this->getCustomerPayloadWithClient(self::createClient())
            : ['value' => 'Pinned'];
    }
}
