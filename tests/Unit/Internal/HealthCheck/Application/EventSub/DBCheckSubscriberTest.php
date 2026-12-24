<?php

declare(strict_types=1);

namespace App\Tests\Unit\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Application\EventSub\DBCheckSubscriber;
use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class DBCheckSubscriberTest extends UnitTestCase
{
    private Connection&MockObject $connection;
    private DBCheckSubscriber $subscriber;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createMock(Connection::class);
        $this->subscriber = new DBCheckSubscriber($this->connection);
    }

    public function testOnHealthCheckSuccess(): void
    {
        $result = $this->createMock(Result::class);
        $result->expects($this->once())->method('fetchOne')->willReturn(1);
        $this->connection->expects($this->once())
            ->method('executeQuery')
            ->with('SELECT 1')
            ->willReturn($result);

        $this->subscriber->onHealthCheck(new HealthCheckEvent());
    }

    public function testOnHealthCheckFailure(): void
    {
        $this->connection->expects($this->once())
            ->method('executeQuery')
            ->willThrowException(new RuntimeException('Unable to connect'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to connect');

        $this->subscriber->onHealthCheck(new HealthCheckEvent());
    }

    public function testRegistersHealthCheckListenerAttribute(): void
    {
        $listener = (new ReflectionClass(DBCheckSubscriber::class))
            ->getAttributes(AsEventListener::class)[0]
            ->newInstance();

        $this->assertSame(HealthCheckEvent::class, $listener->event);
        $this->assertSame('onHealthCheck', $listener->method);
    }
}
