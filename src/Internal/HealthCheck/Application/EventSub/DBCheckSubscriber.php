<?php

declare(strict_types=1);

namespace App\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: HealthCheckEvent::class, method: 'onHealthCheck')]
final class DBCheckSubscriber extends BaseHealthCheckSubscriber
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function onHealthCheck(HealthCheckEvent $event): void
    {
        // A real round trip: it fails if the database or the pooler is down.
        $this->connection->executeQuery('SELECT 1')->fetchOne();
    }
}
