<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use Redis;
use RedisException;
use stdClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * With the Valkey server of the compose stack.
 */
final class CacheConnectionTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{callable(HttpKernelInterface): object, string}>
     */
    public function startsOfWork(): iterable
    {
        yield 'a request' => [
            static fn (HttpKernelInterface $kernel): object => new RequestEvent(
                $kernel,
                Request::create('/api/health'),
                HttpKernelInterface::MAIN_REQUEST
            ),
            KernelEvents::REQUEST,
        ];
        yield 'a message' => [
            static fn (): object => new WorkerMessageReceivedEvent(
                new Envelope(new stdClass()),
                'domain-events'
            ),
            WorkerMessageReceivedEvent::class,
        ];
    }

    /**
     * @dataProvider startsOfWork
     *
     * @param callable(HttpKernelInterface): object $event
     */
    public function testAProcessUsesTheCacheAgainAfterAnOutage(callable $event, string $name): void
    {
        $connection = self::getContainer()->get('app.test.cache.connection');
        self::assertTrue($connection->ping());
        $this->breakConnection($connection);

        self::getContainer()->get(EventDispatcherInterface::class)
            ->dispatch($event(self::getContainer()->get('http_kernel')), $name);

        self::assertTrue($connection->ping());
    }

    /**
     * What a client goes through when the server is away while it connects again.
     */
    private function breakConnection(Redis $connection): void
    {
        try {
            $connection->connect('127.0.0.1', 1, 0.2);
            self::fail('Nothing should answer on this port.');
        } catch (RedisException) {
            self::assertFalse($connection->isConnected());
        }
    }
}
