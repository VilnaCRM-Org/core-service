<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\EventListener;

use Redis;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\VarExporter\LazyObjectInterface;

/**
 * Replaces a broken connection to the cache before each request and each message. The client never
 * connects again after one failed attempt, so without this a process would stay without the cache
 * until its end. A connection that works is kept.
 */
#[AsEventListener(event: RequestEvent::class, priority: 1024)]
#[AsEventListener(event: WorkerMessageReceivedEvent::class, priority: 1024)]
final readonly class CacheConnectionListener
{
    public function __construct(private Redis&LazyObjectInterface $connection)
    {
    }

    public function __invoke(): void
    {
        // The first check keeps a connection that nobody used from being opened here.
        if ($this->connection->isLazyObjectInitialized() && ! $this->connection->isConnected()) {
            $this->connection->resetLazyObject();
        }
    }
}
