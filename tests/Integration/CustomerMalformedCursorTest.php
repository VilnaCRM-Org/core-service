<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * Pins what happens to a ULID range that cannot be understood.
 *
 * @behaviour-delta CS-6: MalformedUlidCursorIsIgnoredTest. The MongoDB
 * implementation silently ignores such a range and returns the whole
 * collection; S32.3 answers 400 application/problem+json instead.
 */
final class CustomerMalformedCursorTest extends BaseApiCase
{
    private const string ULID = '01JKX8XGHVDZ46MWYMZT94YER4';

    /**
     * @dataProvider malformedRanges
     *
     * @group behaviour-delta
     */
    public function testMalformedUlidCursorIsIgnored(string $query): void
    {
        foreach (['/api/customers', '/api/customer_types', '/api/customer_statuses'] as $path) {
            $this->createEntity($path, $this->payload($path));

            $response = self::createClient()->request('GET', $path . '?' . $query);

            self::assertSame(200, $response->getStatusCode());
            self::assertGreaterThan(0, $response->toArray()['totalItems']);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public function malformedRanges(): iterable
    {
        yield 'malformed value' => ['ulid[lt]=not-a-ulid'];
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
