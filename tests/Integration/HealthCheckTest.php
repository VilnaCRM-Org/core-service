<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Internal\HealthCheck\Application\EventSub\BrokerCheckSubscriber;
use App\Internal\HealthCheck\Application\EventSub\DBCheckSubscriber;
use App\Shared\Application\Observability\Metric\MessagingBrokerUpMetric;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Exception\CacheException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Cache\CacheInterface;

final class HealthCheckTest extends BaseApiCase
{
    public function testNormalHealthCheck(): void
    {
        $client = self::createClient();
        $response = $client->request('GET', '/api/health');
        $this->assertEquals(
            Response::HTTP_NO_CONTENT,
            $response->getStatusCode()
        );
    }

    public function testHealthCheckWithCacheFailure(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $testContainer = $client->getContainer()->get('test.service_container');

        $cacheMock = $this->createCacheMock();
        $testContainer->set(CacheInterface::class, $cacheMock);

        $this->assertHealthy($client);
    }

    public function testHealthCheckWithBrokerFailure(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $testContainer = $client->getContainer()->get('test.service_container');

        $metrics = new BusinessMetricsEmitterSpy();
        $testContainer->set(
            BrokerCheckSubscriber::class,
            new BrokerCheckSubscriber('127.0.0.1:1', $metrics, new NullLogger())
        );

        $this->assertHealthy($client);
        $this->assertEquals([new MessagingBrokerUpMetric(false)], $metrics->emittedRaw());
    }

    public function testHealthCheckWithDatabaseFailure(): void
    {
        self::ensureKernelShutdown();
        $client = self::createClient();
        $testContainer = $client->getContainer()->get('test.service_container');

        $dbSubscriberMock = $this->getMockBuilder(
            DBCheckSubscriber::class
        )
            ->disableOriginalConstructor()
            ->getMock();
        $dbSubscriberMock->method('onHealthCheck')
            ->willThrowException(new \Exception('Database error'));

        $testContainer->set(DBCheckSubscriber::class, $dbSubscriberMock);

        $response = $client->request('GET', '/api/health');
        $content = $response->getContent(false);
        $this->assertEquals(
            Response::HTTP_INTERNAL_SERVER_ERROR,
            $response->getStatusCode()
        );
        $this->assertStringContainsString('Database error', $content);
    }

    private function assertHealthy(Client $client): void
    {
        $response = $client->request('GET', '/api/health');

        $this->assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        $this->assertSame('', $response->getContent());
    }

    private function createCacheMock(): CacheInterface
    {
        $cacheMock = $this->getMockForAbstractClass(
            CacheInterface::class,
            [],
            '',
            false,
            true,
            true,
            ['reset']
        );
        $cacheMock->method('get')
            ->willThrowException(new CacheException('Cache is not working'));
        $cacheMock->method('reset')->willReturn(null);

        return $cacheMock;
    }
}
