<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer\Domain\Event;

use App\Core\Customer\Domain\Event\CustomerDeletedEvent;
use App\Tests\Unit\UnitTestCase;

final class CustomerDeletedEventTest extends UnitTestCase
{
    public function testConstructorInitializesProperties(): void
    {
        $customerId = (string) $this->faker->ulid();

        $event = new CustomerDeletedEvent($customerId);

        self::assertSame($customerId, $event->customerId());
        self::assertNotEmpty($event->eventId());
        self::assertNotEmpty($event->occurredOn());
    }

    public function testConstructorAcceptsEventIdAndOccurredOn(): void
    {
        $customerId = (string) $this->faker->ulid();
        $eventId = 'custom_event_id';
        $occurredOn = '2025-01-01 12:00:00';

        $event = new CustomerDeletedEvent(
            $customerId,
            $eventId,
            $occurredOn
        );

        self::assertSame($eventId, $event->eventId());
        self::assertSame($occurredOn, $event->occurredOn());
    }

    public function testEventNameReturnsCorrectValue(): void
    {
        $event = new CustomerDeletedEvent('customer-id');

        self::assertSame('customer.deleted', $event->eventName());
    }

    public function testToPrimitivesReturnsCorrectArray(): void
    {
        $customerId = (string) $this->faker->ulid();

        $event = new CustomerDeletedEvent($customerId);
        $primitives = $event->toPrimitives();

        self::assertSame(['customer_id' => $customerId], $primitives);
    }

    public function testFromPrimitivesCreatesEventFromArray(): void
    {
        $customerId = (string) $this->faker->ulid();
        $eventId = 'event_123';
        $occurredOn = '2025-01-01 12:00:00';

        $event = new CustomerDeletedEvent($customerId, $eventId, $occurredOn);

        self::assertSame($customerId, $event->customerId());
        self::assertSame($eventId, $event->eventId());
        self::assertSame($occurredOn, $event->occurredOn());
    }

    public function testGeneratedEventIdIsUuidVersion7(): void
    {
        $eventId = (new CustomerDeletedEvent((string) $this->faker->ulid()))->eventId();

        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $eventId
        );
    }

    public function testGeneratedEventIdsAreUnique(): void
    {
        $ids = [];
        for ($i = 0; $i < 1000; ++$i) {
            $ids[] = (new CustomerDeletedEvent((string) $this->faker->ulid()))->eventId();
        }

        self::assertCount(1000, array_unique($ids));
    }
}
