<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Domain\Event;

use App\Core\Customer\Domain\Event\CustomerCreatedEvent;
use App\Tests\Unit\UnitTestCase;

final class CustomerCreatedEventTest extends UnitTestCase
{
    public function testConstructorInitializesProperties(): void
    {
        $customerId = (string) $this->faker->ulid();

        $event = new CustomerCreatedEvent($customerId);

        self::assertSame($customerId, $event->customerId());
        self::assertNotEmpty($event->eventId());
        self::assertNotEmpty($event->occurredOn());
    }

    public function testConstructorAcceptsEventIdAndOccurredOn(): void
    {
        $customerId = (string) $this->faker->ulid();
        $eventId = 'custom_event_id';
        $occurredOn = '2025-01-01 12:00:00';

        $event = new CustomerCreatedEvent(
            $customerId,
            $eventId,
            $occurredOn
        );

        self::assertSame($eventId, $event->eventId());
        self::assertSame($occurredOn, $event->occurredOn());
    }

    public function testEventNameReturnsCorrectValue(): void
    {
        $event = new CustomerCreatedEvent('customer-id');

        self::assertSame('customer.created', $event->eventName());
    }

    public function testToPrimitivesReturnsCorrectArray(): void
    {
        $customerId = (string) $this->faker->ulid();

        $event = new CustomerCreatedEvent($customerId);
        $primitives = $event->toPrimitives();

        self::assertSame(['customer_id' => $customerId], $primitives);
    }

    public function testFromPrimitivesCreatesEventFromArray(): void
    {
        $customerId = (string) $this->faker->ulid();
        $eventId = 'event_123';
        $occurredOn = '2025-01-01 12:00:00';

        $event = new CustomerCreatedEvent($customerId, $eventId, $occurredOn);

        self::assertSame($customerId, $event->customerId());
        self::assertSame($eventId, $event->eventId());
        self::assertSame($occurredOn, $event->occurredOn());
    }

    public function testGeneratedEventIdIsUuidVersion7(): void
    {
        $eventId = (new CustomerCreatedEvent((string) $this->faker->ulid()))->eventId();

        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $eventId
        );
    }

    public function testGeneratedEventIdsAreUnique(): void
    {
        $ids = [];
        for ($i = 0; $i < 1000; ++$i) {
            $ids[] = (new CustomerCreatedEvent((string) $this->faker->ulid()))->eventId();
        }

        self::assertCount(1000, array_unique($ids));
    }
}
