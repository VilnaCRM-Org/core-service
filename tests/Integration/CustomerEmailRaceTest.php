<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Customer\Domain\Repository\CustomerRepositoryInterface;

/**
 * Two writes can pass the unique-email validator at the same time. The one that
 * loses at the unique index gets the same answer as an ordinary duplicate.
 */
final class CustomerEmailRaceTest extends BaseApiCase
{
    private const string EMAIL = 'race@example.com';
    private const string WINNER_EMAIL = 'winner@example.com';

    /**
     * @dataProvider writes
     */
    public function testALostRaceLooksLikeADuplicate(string $method, bool $isGraphQl): void
    {
        $payload = $this->getCustomerPayloadWithClient(self::createClient());
        $iri = $this->createEntity('/api/customers', $payload);
        $payload['email'] = self::WINNER_EMAIL;
        $this->createEntity('/api/customers', $payload);
        $payload['email'] = self::EMAIL;

        $lost = $this->loseTheRace($method, $isGraphQl, $iri, $payload);
        $duplicate = $this->write($method, $isGraphQl, $iri, $payload);

        self::assertStringContainsString('This email address is already registered', $lost);
        self::assertSame($duplicate, $lost);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public function writes(): iterable
    {
        yield 'REST POST' => ['POST', false];
        yield 'REST PUT' => ['PUT', false];
        yield 'REST PATCH' => ['PATCH', false];
        yield 'GraphQL create' => ['createCustomer', true];
        yield 'GraphQL update' => ['updateCustomer', true];
    }

    /**
     * The cached "nobody uses it" answer lets the validator pass, although the
     * address was taken in the meantime.
     *
     * @param array<string, string|bool> $payload
     */
    private function loseTheRace(
        string $method,
        bool $isGraphQl,
        string $iri,
        array $payload
    ): string {
        self::getContainer()->get(CustomerRepositoryInterface::class)->findByEmail(self::EMAIL);
        self::getContainer()->get('doctrine.dbal.default_connection')->executeStatement(
            'UPDATE customers SET email = :email WHERE email = :old',
            ['email' => self::EMAIL, 'old' => self::WINNER_EMAIL]
        );

        $answer = $this->write($method, $isGraphQl, $iri, $payload);
        self::getContainer()->get('cache.customer')->clear();

        return $answer;
    }

    /**
     * @param array<string, string|bool> $payload
     */
    private function write(string $method, bool $isGraphQl, string $iri, array $payload): string
    {
        return $isGraphQl
            ? $this->writeGraphQl($method, $iri, $payload)
            : $this->writeRest($method, $iri, $payload);
    }

    /**
     * @param array<string, string|bool> $payload
     */
    private function writeRest(string $method, string $iri, array $payload): string
    {
        $response = self::createClient()->request(
            $method,
            $method === 'POST' ? '/api/customers' : $iri,
            [
                'headers' => ['Content-Type' => $method === 'PATCH'
                    ? 'application/merge-patch+json'
                    : 'application/ld+json',
                ],
                'body' => json_encode($payload, JSON_THROW_ON_ERROR),
            ]
        );
        self::assertSame(422, $response->getStatusCode());

        return $this->withoutTrace($response->toArray(false));
    }

    /**
     * @param array<string, string|bool> $payload
     */
    private function writeGraphQl(string $mutation, string $iri, array $payload): string
    {
        $input = $mutation === 'createCustomer'
            ? $payload
            : ['id' => $iri, 'email' => self::EMAIL];
        $response = self::createClient()->request('POST', '/api/graphql', [
            'headers' => ['Content-Type' => 'application/json'],
            'json' => [
                'query' => sprintf(
                    'mutation($input: %1$sInput!) { %1$s(input: $input) { customer { id } } }',
                    $mutation
                ),
                'variables' => ['input' => $input],
            ],
        ]);

        return $this->withoutTrace($response->toArray(false)['errors'][0]);
    }

    /**
     * @param array<string, string|int|array|null> $error
     */
    private function withoutTrace(array $error): string
    {
        return json_encode(
            array_intersect_key($error, array_flip(['message', 'title', 'detail', 'status', 'violations'])),
            JSON_THROW_ON_ERROR
        );
    }
}
