<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer\Infrastructure;

use App\Tests\Integration\BaseApiCase;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * With the Valkey server down, every Customer path still answers from the database.
 */
final class CacheOutageTest extends BaseApiCase
{
    /**
     * @psalm-suppress UndefinedClass The adapter also names clients that are not installed.
     */
    public function testReadsAndWritesWorkWithoutTheCache(): void
    {
        $client = $this->createSameKernelClient();
        $client->getContainer()->get('test.service_container')->set(
            'cache.customer',
            new TagAwareAdapter(new RedisAdapter(RedisAdapter::createConnection(
                'redis://127.0.0.1:1?timeout=0.2',
                ['lazy' => true]
            ), 'cs'))
        );
        $payload = $this->getCustomerPayloadWithClient($client);

        $iri = $this->createEntityWithClient($client, '/api/customers', $payload);

        $read = $client->request('GET', $iri)->toArray();
        self::assertSame($payload['email'], $read['email']);
        self::assertSame(
            1,
            $client->request('GET', '/api/customers')->toArray()['totalItems']
        );

        $client->request('PUT', $iri, [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'json' => ['initials' => 'AB'] + $payload,
        ]);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('AB', $client->request('GET', $iri)->toArray()['initials']);

        $client->request('DELETE', $iri);
        self::assertResponseStatusCodeSame(204);
        $client->request('GET', $iri);
        self::assertResponseStatusCodeSame(404);
    }
}
