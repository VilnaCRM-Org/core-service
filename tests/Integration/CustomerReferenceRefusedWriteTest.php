<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * A type or status write that the unique index refuses leaves nothing behind: no
 * value in a cached answer, and no effect on the other writes of the request.
 */
final class CustomerReferenceRefusedWriteTest extends BaseApiCase
{
    private const string TAKEN = 'Taken';
    private const string OWN = 'Own';
    private const array COLLECTIONS = [
        'type' => '/api/customer_types',
        'status' => '/api/customer_statuses',
    ];

    /**
     * @dataProvider resources
     */
    public function testOtherMutationsOfTheRequestAreStored(string $name, string $collection): void
    {
        $this->createEntity($collection, ['value' => self::TAKEN]);
        $iri = $this->createEntity($collection, ['value' => self::OWN]);

        $answer = $this->graphQl(sprintf(
            'mutation {
                first: create%1$s(input: {value: "First"}) { clientMutationId }
                refusedUpdate: update%1$s(input: {id: "%2$s", value: "%3$s"}) { clientMutationId }
                refusedCreate: create%1$s(input: {value: "%3$s"}) { clientMutationId }
                last: update%1$s(input: {id: "%2$s", value: "Last"}) { clientMutationId }
            }',
            $name,
            $iri,
            self::TAKEN
        ));

        self::assertSame(
            [['refusedUpdate'], ['refusedCreate']],
            array_column($answer['errors'], 'path')
        );
        $stored = array_column($this->jsonRequest('GET', $collection)['member'], 'value');
        self::assertEqualsCanonicalizing(['First', 'Last', self::TAKEN], $stored);
    }

    public function testACustomerKeepsShowingTheOldValues(): void
    {
        $references = [];
        foreach (self::COLLECTIONS as $field => $collection) {
            $this->createEntity($collection, ['value' => self::TAKEN]);
            $references[$field] = $this->createEntity($collection, ['value' => self::OWN]);
        }
        $customer = $this->createEntity('/api/customers', $references + [
            'initials' => 'JD',
            'email' => 'refused@example.com',
            'phone' => '0123456789',
            'leadSource' => 'Test',
            'confirmed' => true,
        ]);
        $client = $this->createSameKernelClient();
        $before = $this->jsonRequestWithClient($client, 'GET', $customer);

        foreach ($references as $iri) {
            $response = $client->request('PUT', $iri, [
                'headers' => ['Content-Type' => 'application/ld+json'],
                'json' => ['value' => self::TAKEN],
            ]);
            self::assertSame(422, $response->getStatusCode());
        }

        $after = $this->jsonRequestWithClient($client, 'GET', $customer);
        self::assertSame(self::OWN, $after['type']['value']);
        self::assertSame(self::OWN, $after['status']['value']);
        self::assertSame($before, $after);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function resources(): iterable
    {
        yield 'type' => ['CustomerType', self::COLLECTIONS['type']];
        yield 'status' => ['CustomerStatus', self::COLLECTIONS['status']];
    }

    /**
     * @return array<string, array<int|string, array|string|null>|null>
     */
    private function graphQl(string $query): array
    {
        return self::createClient()->request('POST', '/api/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => ['query' => $query],
        ])->toArray(false);
    }
}
