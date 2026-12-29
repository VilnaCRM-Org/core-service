<?php

declare(strict_types=1);

namespace App\Tests\Unit\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Application\EventSub\CacheCheckSubscriber;
use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use App\Tests\Unit\UnitTestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\Cache\CacheInterface;

final class CacheCheckSubscriberTest extends UnitTestCase
{
    private CacheInterface $cache;
    private LoggerInterface $logger;
    private CacheCheckSubscriber $subscriber;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = $this->createMock(CacheInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->subscriber = new CacheCheckSubscriber($this->cache, $this->logger);
    }

    public function testOnHealthCheck(): void
    {
        $this->cache->expects($this->once())
            ->method('get')
            ->with(
                $this->equalTo('health_check'),
                $this->isInstanceOf(\Closure::class)
            )->willReturnCallback(
                static function (string $key, callable $callback) {
                    self::assertSame('ok', $callback());

                    return 'ok';
                }
            );

        $event = new HealthCheckEvent();
        $this->subscriber->onHealthCheck($event);
    }

    public function testCacheFailureIsLoggedAndNotFatal(): void
    {
        $failure = new \RuntimeException('connection refused');
        $this->cache->method('get')->willThrowException($failure);
        $this->logger->expects($this->once())
            ->method('warning')
            ->with(
                'Health check degraded: the cache is unavailable',
                ['error_code' => 'cache_unavailable', 'exception' => $failure]
            );

        $this->subscriber->onHealthCheck(new HealthCheckEvent());
    }

    public function testRegistersHealthCheckListenerAttribute(): void
    {
        $listener = (new ReflectionClass(CacheCheckSubscriber::class))
            ->getAttributes(AsEventListener::class)[0]
            ->newInstance();

        $this->assertSame(HealthCheckEvent::class, $listener->event);
        $this->assertSame('onHealthCheck', $listener->method);
    }
}
