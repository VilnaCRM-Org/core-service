<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\EventListener;

use App\Shared\Infrastructure\EventListener\CacheConnectionListener;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\Cache\Traits\Redis6Proxy;

final class CacheConnectionListenerTest extends UnitTestCase
{
    public function testReplacesABrokenConnection(): void
    {
        $connection = $this->createMock(Redis6Proxy::class);
        $connection->method('isLazyObjectInitialized')->willReturn(true);
        $connection->method('isConnected')->willReturn(false);
        $connection->expects(self::once())->method('resetLazyObject');

        (new CacheConnectionListener($connection))();
    }

    public function testKeepsAConnectionThatWorks(): void
    {
        $connection = $this->createMock(Redis6Proxy::class);
        $connection->method('isLazyObjectInitialized')->willReturn(true);
        $connection->method('isConnected')->willReturn(true);
        $connection->expects(self::never())->method('resetLazyObject');

        (new CacheConnectionListener($connection))();
    }

    public function testDoesNotOpenAConnectionThatNobodyUsed(): void
    {
        $connection = $this->createMock(Redis6Proxy::class);
        $connection->method('isLazyObjectInitialized')->willReturn(false);
        $connection->expects(self::never())->method('isConnected');
        $connection->expects(self::never())->method('resetLazyObject');

        (new CacheConnectionListener($connection))();
    }
}
