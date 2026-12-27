<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use ApiPlatform\Symfony\Bundle\Test\Client;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The value of a type and of a status is unique. A refused write answers like a
 * failed validator, changes nothing and leaves the application usable.
 */
final class CustomerReferenceUniqueValueTest extends BaseApiCase
{
    private const string MESSAGE = 'This value is already in use';
    private const string TAKEN = 'VIP';
    private const string OWN = 'Regular';

    /**
     * @dataProvider restWrites
     */
    public function testRestRefusesATakenValue(
        string $collection,
        string $method
    ): void {
        $taken = $this->createEntity($collection, ['value' => self::TAKEN]);
        $iri = $this->createEntity($collection, ['value' => self::OWN]);

        $uri = $method === 'POST' ? $collection : $iri;
        $client = $this->createSameKernelClient();

        $response = $this->rest($method, $uri, self::TAKEN, $client);

        self::assertSame(422, $response->getStatusCode());
        $violations = $response->toArray(false)['violations'];
        self::assertCount(1, $violations);
        self::assertSame('value', $violations[0]['propertyPath']);
        self::assertSame(self::MESSAGE, $violations[0]['message']);
        $this->assertStored($collection, [$taken => self::TAKEN, $iri => self::OWN]);

        $next = $this->rest($method, $uri, 'Free', $client);
        self::assertSame($method === 'POST' ? 201 : 200, $next->getStatusCode());
    }

    /**
     * @dataProvider restUpdates
     */
    public function testRestAcceptsTheOwnValueAndAnotherCase(
        string $collection,
        string $method
    ): void {
        $this->createEntity($collection, ['value' => self::TAKEN]);
        $iri = $this->createEntity($collection, ['value' => self::OWN]);

        self::assertSame(200, $this->rest($method, $iri, self::OWN)->getStatusCode());
        self::assertSame(200, $this->rest($method, $iri, 'vip')->getStatusCode());
        self::assertSame(201, $this->rest('POST', $collection, 'Vip')->getStatusCode());
    }

    /**
     * @dataProvider graphQlWrites
     */
    public function testGraphQlRefusesATakenValue(
        string $collection,
        string $mutation
    ): void {
        $taken = $this->createEntity($collection, ['value' => self::TAKEN]);
        $iri = $this->createEntity($collection, ['value' => self::OWN]);
        $id = str_starts_with($mutation, 'update') ? ['id' => $iri] : [];

        $client = $this->createSameKernelClient();

        $answer = $this->graphQl($mutation, $id + ['value' => self::TAKEN], $client);

        self::assertCount(1, $answer['errors']);
        self::assertSame(422, $answer['errors'][0]['extensions']['status']);
        self::assertSame(
            [['path' => 'value', 'message' => self::MESSAGE]],
            array_map(
                static fn (array $violation): array => [
                    'path' => $violation['path'],
                    'message' => $violation['message'],
                ],
                $answer['errors'][0]['extensions']['violations']
            )
        );
        $this->assertStored($collection, [$taken => self::TAKEN, $iri => self::OWN]);
        self::assertArrayNotHasKey(
            'errors',
            $this->graphQl($mutation, $id + ['value' => 'vip'], $client)
        );
    }

    /**
     * @dataProvider graphQlUpdates
     */
    public function testGraphQlAcceptsTheOwnValue(
        string $collection,
        string $mutation
    ): void {
        $iri = $this->createEntity($collection, ['value' => self::OWN]);

        $answer = $this->graphQl($mutation, ['id' => $iri, 'value' => self::OWN]);

        self::assertArrayNotHasKey('errors', $answer);
        $this->assertStored($collection, [$iri => self::OWN]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function restWrites(): iterable
    {
        foreach (['/api/customer_types', '/api/customer_statuses'] as $collection) {
            foreach (['POST', 'PUT', 'PATCH'] as $method) {
                yield $method . ' ' . $collection => [$collection, $method];
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function restUpdates(): iterable
    {
        foreach ($this->restWrites() as $name => $write) {
            if ($write[1] !== 'POST') {
                yield $name => $write;
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function graphQlWrites(): iterable
    {
        yield 'create type' => ['/api/customer_types', 'createCustomerType'];
        yield 'create status' => ['/api/customer_statuses', 'createCustomerStatus'];
        yield from $this->graphQlUpdates();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function graphQlUpdates(): iterable
    {
        yield 'update type' => ['/api/customer_types', 'updateCustomerType'];
        yield 'update status' => ['/api/customer_statuses', 'updateCustomerStatus'];
    }

    private function rest(
        string $method,
        string $uri,
        string $value,
        ?Client $client = null
    ): ResponseInterface {
        return ($client ?? self::createClient())->request($method, $uri, [
            'headers' => ['Content-Type' => $method === 'PATCH'
                ? 'application/merge-patch+json'
                : 'application/ld+json',
            ],
            'body' => json_encode(['value' => $value], JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @param array<string, string> $input
     *
     * @return array<string, array<int|string, array|string|int|null>|null>
     */
    private function graphQl(string $mutation, array $input, ?Client $client = null): array
    {
        $resource = lcfirst(substr($mutation, strlen('create')));

        return ($client ?? self::createClient())->request('POST', '/api/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'query' => sprintf(
                    'mutation($input: %1$sInput!) { %1$s(input: $input) { %2$s { id } } }',
                    $mutation,
                    $resource
                ),
                'variables' => ['input' => $input],
            ],
        ])->toArray(false);
    }

    /**
     * @param array<string, string> $expected values by IRI
     */
    private function assertStored(string $collection, array $expected): void
    {
        $members = self::createClient()->request('GET', $collection)->toArray()['member'];
        $stored = array_column($members, 'value', '@id');
        ksort($stored);
        ksort($expected);

        self::assertSame($expected, $stored);
    }
}
