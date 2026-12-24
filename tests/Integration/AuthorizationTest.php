<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Tests\Support\Security\AccessTokenFactory;
use Jose\Component\KeyManagement\JWKFactory;
use Symfony\Component\BrowserKit\Cookie;

/**
 * The service proves the caller itself (#330) and lets only administrators change types and
 * statuses (#332).
 */
final class AuthorizationTest extends BaseGraphQLCase
{
    private const OPERATIONS = [
        ['GET', '/api/customers'],
        ['POST', '/api/customers'],
        ['GET', '/api/customers/%s'],
        ['PUT', '/api/customers/%s'],
        ['PATCH', '/api/customers/%s'],
        ['DELETE', '/api/customers/%s'],
        ['GET', '/api/customer_types'],
        ['GET', '/api/customer_types/%s'],
        ['GET', '/api/customer_statuses'],
        ['GET', '/api/customer_statuses/%s'],
        ['POST', '/api/graphql'],
        ['GET', '/api/graphql'],
        ...self::REFERENCE_WRITES,
    ];
    private const REFERENCE_WRITES = [
        ['POST', '/api/customer_types'],
        ['PUT', '/api/customer_types/%s'],
        ['PATCH', '/api/customer_types/%s'],
        ['DELETE', '/api/customer_types/%s'],
        ['POST', '/api/customer_statuses'],
        ['PUT', '/api/customer_statuses/%s'],
        ['PATCH', '/api/customer_statuses/%s'],
        ['DELETE', '/api/customer_statuses/%s'],
    ];

    public function testEveryOperationNeedsAToken(): void
    {
        foreach (self::OPERATIONS as [$method, $path]) {
            self::assertSame(401, $this->statusOf($this->clientWith(null), $method, $path), $method . ' ' . $path);
        }
    }

    public function testEveryOperationRefusesATokenOfAService(): void
    {
        $token = (new AccessTokenFactory())->create('ROLE_SERVICE');

        foreach (self::OPERATIONS as [$method, $path]) {
            self::assertSame(403, $this->statusOf($this->clientWith($token), $method, $path), $method . ' ' . $path);
        }
    }

    public function testAUserDoesNotChangeTypesAndStatuses(): void
    {
        $token = (new AccessTokenFactory())->create('ROLE_USER');

        foreach (self::REFERENCE_WRITES as [$method, $path]) {
            self::assertSame(403, $this->statusOf($this->clientWith($token), $method, $path), $method . ' ' . $path);
        }
    }

    public function testAUserDoesNotChangeTypesAndStatusesWithGraphQl(): void
    {
        $type = $this->createEntity('/api/customer_types', ['value' => 'kept']);
        $status = $this->createEntity('/api/customer_statuses', ['value' => 'kept']);
        $client = $this->clientWith((new AccessTokenFactory())->create('ROLE_USER'));
        $client->disableReboot();

        foreach (['CustomerType' => $type, 'CustomerStatus' => $status] as $name => $iri) {
            foreach (
                [
                    'create' . $name => 'value: "new"',
                    'update' . $name => 'id: "' . $iri . '", value: "new"',
                    'delete' . $name => 'id: "' . $iri . '"',
                ] as $mutation => $input
            ) {
                $query = sprintf('mutation { %s(input: {%s}) { clientMutationId } }', $mutation, $input);
                $answer = $this->graphqlRequestWithClient($client, $query);

                self::assertSame(403, $answer['errors'][0]['extensions']['status'] ?? null, json_encode($answer));
            }
        }

        self::assertSame('kept', $this->jsonRequest('GET', $type)['value']);
        self::assertSame('kept', $this->jsonRequest('GET', $status)['value']);
    }

    public function testAUserWorksWithCustomers(): void
    {
        $token = (new AccessTokenFactory())->create('ROLE_USER');

        self::assertSame(200, $this->statusOf($this->clientWith($token), 'GET', '/api/customers'));
        self::assertSame(200, $this->statusOf($this->clientWith($token), 'GET', '/api/customer_types'));
        self::assertSame(404, $this->statusOf($this->clientWith($token), 'DELETE', '/api/customers/%s'));
    }

    public function testTheTokenOfABrowserComesInACookie(): void
    {
        $client = $this->clientWith(null);
        $client->getCookieJar()->set(new Cookie(
            '__Host-auth_token',
            (new AccessTokenFactory())->create('ROLE_USER')
        ));

        $client->request('GET', 'https://localhost/api/customers');

        self::assertResponseIsSuccessful();
    }

    public function testAnUnacceptableTokenIsRefused(): void
    {
        $unacceptable = [
            'expired' => ['exp' => time() - 1],
            'not valid yet' => ['nbf' => time() + 60],
            'another issuer' => ['iss' => 'someone-else'],
            'another audience' => ['aud' => 'another-api'],
            'no expiry' => ['exp' => null],
            'no issuer' => ['iss' => null],
            'no audience' => ['aud' => null],
            'no subject' => ['sub' => null],
            'a list as subject' => ['sub' => ['admin']],
            'no roles' => ['roles' => null],
            'empty roles' => ['roles' => []],
            'roles as text' => ['roles' => 'ROLE_ADMIN'],
            'an empty role' => ['roles' => ['']],
        ];

        foreach ($unacceptable as $reason => $claims) {
            $token = (new AccessTokenFactory())->create('ROLE_ADMIN', $claims);

            self::assertSame(
                401,
                $this->statusOf($this->clientWith($token), 'GET', '/api/customers'),
                $reason
            );
        }
    }

    public function testAPublicPageIgnoresABadToken(): void
    {
        self::assertSame(204, $this->statusOf($this->clientWith('expired'), 'GET', '/api/health'));
        self::assertSame(200, $this->statusOf($this->clientWith('expired'), 'GET', '/api/docs'));
        self::assertSame(404, $this->statusOf($this->clientWith('expired'), 'GET', '/metrics/app'));
    }

    public function testATokenOfAnotherKeyIsRefused(): void
    {
        $token = (new AccessTokenFactory())->create('ROLE_ADMIN', [], JWKFactory::createRSAKey(2048));

        self::assertSame(401, $this->statusOf($this->clientWith($token), 'GET', '/api/customers'));
    }

    public function testAnUnsignedTokenIsRefused(): void
    {
        [, $payload] = explode('.', (new AccessTokenFactory())->create('ROLE_ADMIN'));
        $token = rtrim(strtr(base64_encode('{"alg":"none"}'), '+/', '-_'), '=') . '.' . $payload . '.';

        self::assertSame(401, $this->statusOf($this->clientWith($token), 'GET', '/api/customers'));
    }

    public function testAMalformedHeaderIsRefusedAndNoError(): void
    {
        [, $payload, $signature] = explode('.', (new AccessTokenFactory())->create('ROLE_ADMIN'));

        foreach (['{"alg":["RS256"]}', '{"alg":null}', '{}', 'null', '[]', '1'] as $header) {
            $token = rtrim(strtr(base64_encode($header), '+/', '-_'), '=');
            $token .= '.' . $payload . '.' . $signature;

            self::assertSame(
                401,
                $this->statusOf($this->clientWith($token), 'GET', '/api/customers'),
                $header
            );
        }
    }

    private function clientWith(?string $token): Client
    {
        $client = self::createClient();
        $client->getKernelBrowser()->setServerParameters(
            $token === null ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]
        );

        return $client;
    }

    private function statusOf(Client $client, string $method, string $path): int
    {
        $client->request($method, sprintf($path, $this->faker->ulid()), [
            'headers' => [
                'Content-Type' => $method === 'PATCH'
                    ? 'application/merge-patch+json'
                    : 'application/ld+json',
            ],
            'body' => $method === 'GET' ? null : '{"value": "new"}',
        ]);

        return $client->getResponse()->getStatusCode();
    }
}
