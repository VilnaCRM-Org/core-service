<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Tests\Support\HeaderTenantIdResolver;

/**
 * Two tenants share one database, one cache and one process.
 */
final class TenantIsolationTest extends BaseGraphQLCase
{
    private const string FIRST = '01JKX8XGHV0000000000000001';
    private const string SECOND = '01JKX8XGHV0000000000000002';
    private const string MODE = 'CORE_TENANCY_MODE';

    private string $originalMode;
    private ?string $sharedType = null;

    protected function setUp(): void
    {
        $this->originalMode = $_ENV[self::MODE];
        $this->useTenancyMode('multi');

        parent::setUp();

        $this->container->get('cache.customer')->clear();
    }

    protected function tearDown(): void
    {
        $this->useTenancyMode($this->originalMode);

        parent::tearDown();
    }

    public function testACollectionHoldsOnlyTheCustomersOfTheCaller(): void
    {
        $first = $this->givenCustomer(self::FIRST);
        $second = $this->givenCustomer(self::SECOND);

        foreach ([self::FIRST => $first, self::SECOND => $second] as $tenant => $customer) {
            foreach (['', '?ulid[gte]=' . basename($first), '?type.value=shared'] as $query) {
                $page = $this->client($tenant)
                    ->request('GET', '/api/customers' . $query)
                    ->toArray();

                self::assertSame([$customer], array_column($page['member'], '@id'));
                self::assertSame(1, $page['totalItems']);
            }
        }
    }

    public function testAnotherTenantCanNeitherReadNorChangeACustomer(): void
    {
        $customer = $this->givenCustomer(self::FIRST);
        // The owner reads first, so the entry is in the shared cache.
        $before = $this->client(self::FIRST)->request('GET', $customer)->toArray();
        $stranger = $this->client(self::SECOND);

        $this->assertNotFound($stranger, 'GET', $customer);
        $this->assertNotFound($stranger, 'PUT', $customer, $this->payload(self::SECOND));
        $this->assertNotFound($stranger, 'PATCH', $customer, ['initials' => 'Changed']);
        $this->assertNotFound($stranger, 'DELETE', $customer);

        $after = $this->client(self::FIRST)->request('GET', $customer)->toArray();
        self::assertSame($before, $after);
    }

    public function testGraphQlShowsAndChangesOnlyTheCustomersOfTheCaller(): void
    {
        $first = $this->givenCustomer(self::FIRST);
        $second = $this->givenCustomer(self::SECOND);

        $data = $this->graphqlAs(self::SECOND, sprintf(
            '{ customers { totalCount edges { node { id } } }
               own: customer(id: "%s") { id } other: customer(id: "%s") { id } }',
            $second,
            $first
        ))['data'];

        self::assertSame(1, $data['customers']['totalCount']);
        self::assertSame($second, $data['customers']['edges'][0]['node']['id']);
        self::assertSame($second, $data['own']['id']);
        self::assertNull($data['other']);

        foreach ([
            'updateCustomer(input: {id: "%s", initials: "Changed"}) { customer { id } }',
            'deleteCustomer(input: {id: "%s"}) { customer { id } }',
        ] as $mutation) {
            $response = $this->graphqlAs(
                self::SECOND,
                'mutation { ' . sprintf($mutation, $first) . ' }'
            );
            self::assertArrayHasKey('errors', $response);
        }

        $kept = $this->client(self::FIRST)->request('GET', $first)->toArray();
        self::assertNotSame('Changed', $kept['initials']);
    }

    public function testTheSameEmailCanExistOncePerTenant(): void
    {
        $email = 'shared@example.com';
        $this->givenCustomer(self::FIRST, ['email' => $email]);
        $this->givenCustomer(self::SECOND, ['email' => $email]);

        $response = $this->client(self::SECOND)->request('POST', '/api/customers', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'json' => [...$this->payload(self::SECOND), 'email' => $email],
        ]);

        self::assertSame(422, $response->getStatusCode());
    }

    /**
     * @dataProvider unknownTenants
     */
    public function testARequestWithoutAValidTenantIsRejected(?string $tenant): void
    {
        $customer = $this->givenCustomer(self::FIRST);
        $client = $this->client($tenant);

        foreach (['/api/customers', $customer, '/api/customer_types'] as $url) {
            $response = $client->request('GET', $url);
            self::assertSame(401, $response->getStatusCode(), $url);
            self::assertStringNotContainsString(
                basename($customer),
                $response->getContent(false)
            );
        }

        $response = $client->request('POST', self::GRAPHQL_ENDPOINT, [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => ['query' => '{ customers { totalCount } }'],
        ]);
        self::assertSame(401, $response->getStatusCode());
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public function unknownTenants(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'not a ULID' => ["' OR 1=1 --"];
        yield 'not canonical' => [strtolower(self::FIRST)];
    }

    private function useTenancyMode(string $mode): void
    {
        $_ENV[self::MODE] = $mode;
        $_SERVER[self::MODE] = $mode;
    }

    private function client(?string $tenant): Client
    {
        return self::createClient([], [
            'headers' => $tenant === null ? [] : [HeaderTenantIdResolver::HEADER => $tenant],
        ]);
    }

    /**
     * @param array<string, string> $changes
     */
    private function givenCustomer(string $tenant, array $changes = []): string
    {
        return $this->createEntityWithClient(
            $this->client($tenant),
            '/api/customers',
            [...$this->payload($tenant), ...$changes]
        );
    }

    /**
     * @return array<string, string|bool>
     */
    private function payload(string $tenant): array
    {
        $client = $this->client($tenant);

        return [
            ...$this->getCustomerPayloadWithClient($client),
            'type' => $this->sharedType ??=
                $this->createCustomerTypeEntityWithClient($client, 'shared'),
        ];
    }

    /**
     * @param array<string, string|bool> $body
     */
    private function assertNotFound(
        Client $client,
        string $method,
        string $url,
        array $body = []
    ): void {
        $contentType = $method === 'PATCH'
            ? 'application/merge-patch+json'
            : 'application/ld+json';
        $response = $client->request($method, $url, [
            'headers' => ['Content-Type' => $contentType],
            'body' => json_encode($body, JSON_THROW_ON_ERROR),
        ]);

        self::assertSame(404, $response->getStatusCode(), $method);
    }

    /**
     * @return array<string, array<string, array|string|int|null>>
     */
    private function graphqlAs(string $tenant, string $query): array
    {
        return $this->graphqlRequestWithClient($this->client($tenant), $query);
    }
}
