<?php

declare(strict_types=1);

namespace App\Tests\Integration\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Application\EventSub\DBCheckSubscriber;
use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use App\Tests\Integration\BaseApiCase;
use Doctrine\DBAL\Connection;
use ReflectionClass;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class DBCheckSubscriberTest extends BaseApiCase
{
    public function testOnHealthCheckReachesTheDatabase(): void
    {
        $connection = $this->container->get(Connection::class);
        $connection->close();

        (new DBCheckSubscriber($connection))->onHealthCheck(new HealthCheckEvent());

        $this->assertTrue($connection->isConnected());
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
