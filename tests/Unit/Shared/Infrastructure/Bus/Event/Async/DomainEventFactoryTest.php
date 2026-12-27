<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async;

use App\Core\Customer\Domain\Event\CustomerCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerDeletedEvent;
use App\Core\Customer\Domain\Event\CustomerStatusCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerStatusUpdatedEvent;
use App\Core\Customer\Domain\Event\CustomerTypeCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerTypeUpdatedEvent;
use App\Core\Customer\Domain\Event\CustomerUpdatedEvent;
use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventFactory;
use App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async\Stub\StringablePayloadValue;
use App\Tests\Unit\UnitTestCase;
use InvalidArgumentException;

final class DomainEventFactoryTest extends UnitTestCase
{
    private const EVENT_ID = 'event-123';
    private const OCCURRED_ON = '2024-01-15T10:30:00+00:00';

    private DomainEventFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->factory = new DomainEventFactory();
    }

    public function testRestoresKnownCustomerEventsFromEnvelope(): void
    {
        foreach ($this->knownCustomerEventCases() as $case) {
            $event = $this->factory->fromEnvelope(new DomainEventEnvelope(
                eventId: self::EVENT_ID,
                eventName: $case['name'],
                occurredOn: self::OCCURRED_ON,
                body: $case['body']
            ));

            self::assertInstanceOf($case['class'], $event);
            self::assertSame($case['name'], $event->eventName());
            self::assertSame(self::EVENT_ID, $event->eventId());
            self::assertSame(self::OCCURRED_ON, $event->occurredOn());
            self::assertSame($case['expected'], $event->toPrimitives());
        }
    }

    public function testRejectsAnUnknownEvent(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported domain event "customer.renamed".');

        $this->factory->fromEnvelope(new DomainEventEnvelope(
            eventId: self::EVENT_ID,
            eventName: 'customer.renamed',
            occurredOn: self::OCCURRED_ON,
            body: []
        ));
    }

    /**
     * @return list<array{
     *     class: class-string<DomainEvent>,
     *     name: string,
     *     body: array<string, string|object|null>,
     *     expected: array<string, string|null>
     * }>
     */
    private function knownCustomerEventCases(): array
    {
        return [
            [
                'class' => CustomerCreatedEvent::class,
                'name' => 'customer.created',
                'body' => [
                    'customer_id' => 'customer-123',
                ],
                'expected' => [
                    'customer_id' => 'customer-123',
                ],
            ],
            [
                'class' => CustomerUpdatedEvent::class,
                'name' => 'customer.updated',
                'body' => [
                    'customer_id' => 'customer-123',
                ],
                'expected' => [
                    'customer_id' => 'customer-123',
                ],
            ],
            [
                'class' => CustomerDeletedEvent::class,
                'name' => 'customer.deleted',
                'body' => [
                    'customer_id' => 'customer-123',
                ],
                'expected' => [
                    'customer_id' => 'customer-123',
                ],
            ],
            [
                'class' => CustomerStatusCreatedEvent::class,
                'name' => 'customer_status.created',
                'body' => [
                    'customer_status_value' => 'Active',
                    'customer_status_id' => 'status-123',
                ],
                'expected' => [
                    'customer_status_id' => 'status-123',
                    'customer_status_value' => 'Active',
                ],
            ],
            [
                'class' => CustomerStatusUpdatedEvent::class,
                'name' => 'customer_status.updated',
                'body' => [
                    'previous_value' => new StringablePayloadValue('Inactive'),
                    'current_value' => 'Active',
                    'customer_status_id' => 'status-123',
                ],
                'expected' => [
                    'customer_status_id' => 'status-123',
                    'current_value' => 'Active',
                    'previous_value' => 'Inactive',
                ],
            ],
            [
                'class' => CustomerTypeCreatedEvent::class,
                'name' => 'customer_type.created',
                'body' => [
                    'customer_type_value' => 'Lead',
                    'customer_type_id' => 'type-123',
                ],
                'expected' => [
                    'customer_type_id' => 'type-123',
                    'customer_type_value' => 'Lead',
                ],
            ],
            [
                'class' => CustomerTypeUpdatedEvent::class,
                'name' => 'customer_type.updated',
                'body' => [
                    'previous_value' => new StringablePayloadValue('Prospect'),
                    'current_value' => 'Lead',
                    'customer_type_id' => 'type-123',
                ],
                'expected' => [
                    'customer_type_id' => 'type-123',
                    'current_value' => 'Lead',
                    'previous_value' => 'Prospect',
                ],
            ],
        ];
    }
}
