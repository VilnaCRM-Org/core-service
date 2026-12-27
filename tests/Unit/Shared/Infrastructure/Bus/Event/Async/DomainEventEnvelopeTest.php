<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async;

use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Tests\Unit\UnitTestCase;

final class DomainEventEnvelopeTest extends UnitTestCase
{
    public function testHoldsWhatTheEventSays(): void
    {
        $envelope = new DomainEventEnvelope('id', 'customer.created', 'now', ['customer_id' => '1'], 'tenant', 'actor');

        self::assertSame('id', $envelope->eventId());
        self::assertSame('customer.created', $envelope->eventName());
        self::assertSame('now', $envelope->occurredOn());
        self::assertSame(['customer_id' => '1'], $envelope->body());
        self::assertSame('tenant', $envelope->tenantId());
        self::assertSame('actor', $envelope->actorId());
    }

    public function testNeedsNeitherTenantNorActor(): void
    {
        $envelope = new DomainEventEnvelope('id', 'customer.created', 'now', []);

        self::assertNull($envelope->tenantId());
        self::assertNull($envelope->actorId());
    }
}
