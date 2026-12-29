<?php

declare(strict_types=1);

namespace App\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The repositories read the database when the cache fails, so an outage is a degraded state and
 * never fails the health check.
 */
#[AsEventListener(event: HealthCheckEvent::class, method: 'onHealthCheck')]
final class CacheCheckSubscriber extends BaseHealthCheckSubscriber
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly LoggerInterface $logger
    ) {
    }

    public function onHealthCheck(HealthCheckEvent $event): void
    {
        try {
            $this->cache->get('health_check', fn () => $this->cacheMissHandler());
        } catch (\Throwable $exception) {
            $this->logger->warning('Health check degraded: the cache is unavailable', [
                'error_code' => 'cache_unavailable',
                'exception' => $exception,
            ]);
        }
    }

    private function cacheMissHandler(): string
    {
        return 'ok';
    }
}
