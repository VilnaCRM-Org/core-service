<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * @behaviour-delta PostgreSQL cannot store a NUL character. MongoDB could, so
 * these requests used to succeed. Now they are a validation error.
 */
final class CustomerUnstorableTextTest extends BaseApiCase
{
    private const string TEXT = "a\0b";
    private const string MESSAGE = 'This value should not contain NUL characters';

    /**
     * @dataProvider customerFields
     */
    public function testRestRejectsANulInACustomer(string $field): void
    {
        $payload = $this->getCustomerPayloadWithClient(self::createClient());
        $iri = $this->createEntity('/api/customers', $payload);
        $other = [...$payload, 'email' => 'other@example.com', $field => self::TEXT];

        $this->assertRejected('POST', '/api/customers', $other, $field);
        $this->assertRejected('PUT', $iri, $other, $field);
        $this->assertRejected('PATCH', $iri, [$field => self::TEXT], $field);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public function customerFields(): iterable
    {
        yield 'initials' => ['initials'];
        yield 'phone' => ['phone'];
        yield 'leadSource' => ['leadSource'];
    }

    /**
     * @dataProvider referencePaths
     */
    public function testRestRejectsANulInAReference(string $path): void
    {
        $iri = $this->createEntity($path, ['value' => 'valid']);

        foreach (['POST' => $path, 'PUT' => $iri, 'PATCH' => $iri] as $method => $url) {
            $this->assertRejected($method, $url, ['value' => self::TEXT], 'value');
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public function referencePaths(): iterable
    {
        yield 'type' => ['/api/customer_types'];
        yield 'status' => ['/api/customer_statuses'];
    }

    public function testGraphQlRejectsANul(): void
    {
        $response = self::createClient()->request('POST', '/api/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'query' => 'mutation($value: String) {
                createCustomerType(input: {value: $value}) { customerType { id } }
            }',
                'variables' => ['value' => self::TEXT],
            ],
        ]);

        self::assertStringContainsString(
            self::MESSAGE,
            $response->toArray(false)['errors'][0]['message']
        );
    }

    /**
     * @param array<string, string|bool> $body
     */
    private function assertRejected(
        string $method,
        string $url,
        array $body,
        string $field
    ): void {
        $contentType = $method === 'PATCH'
            ? 'application/merge-patch+json'
            : 'application/ld+json';
        $response = self::createClient()->request($method, $url, [
            'headers' => ['Content-Type' => $contentType],
            'body' => json_encode($body, JSON_THROW_ON_ERROR),
        ]);

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString(
            sprintf('%s: %s', $field, self::MESSAGE),
            $response->toArray(false)['detail']
        );
    }
}
