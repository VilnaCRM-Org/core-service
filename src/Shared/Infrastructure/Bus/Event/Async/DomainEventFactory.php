<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Async;

use App\Core\Customer\Domain\Event\CustomerCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerDeletedEvent;
use App\Core\Customer\Domain\Event\CustomerStatusCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerStatusUpdatedEvent;
use App\Core\Customer\Domain\Event\CustomerTypeCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerTypeUpdatedEvent;
use App\Core\Customer\Domain\Event\CustomerUpdatedEvent;
use App\Shared\Domain\Bus\Event\DomainEvent;
use InvalidArgumentException;

final readonly class DomainEventFactory
{
    public function fromEnvelope(DomainEventEnvelope $envelope): DomainEvent
    {
        $eventFactory = $this->eventFactories()[$envelope->eventName()]
            ?? throw new InvalidArgumentException(sprintf(
                'Unsupported domain event "%s".',
                $envelope->eventName()
            ));

        return $eventFactory($envelope, $envelope->body());
    }

    /**
     * @return array<
     *     string,
     *     callable(DomainEventEnvelope, array<string, string|object|null>): DomainEvent
     * >
     */
    private function eventFactories(): array
    {
        return [
            'customer.created' => $this->customerCreatedEvent(...),
            'customer.updated' => $this->customerUpdatedEvent(...),
            'customer.deleted' => $this->customerDeletedEvent(...),
            'customer_status.created' => $this->customerStatusCreatedEvent(...),
            'customer_status.updated' => $this->customerStatusUpdatedEvent(...),
            'customer_type.created' => $this->customerTypeCreatedEvent(...),
            'customer_type.updated' => $this->customerTypeUpdatedEvent(...),
        ];
    }

    /**
     * @param array<string, string|object|null> $body
     */
    private function customerCreatedEvent(
        DomainEventEnvelope $envelope,
        array $body
    ): CustomerCreatedEvent {
        return new CustomerCreatedEvent(
            customerId: (string) $body['customer_id'],
            eventId: $envelope->eventId(),
            occurredOn: $envelope->occurredOn()
        );
    }

    /**
     * @param array<string, string|object|null> $body
     */
    private function customerUpdatedEvent(
        DomainEventEnvelope $envelope,
        array $body
    ): CustomerUpdatedEvent {
        return new CustomerUpdatedEvent(
            customerId: (string) $body['customer_id'],
            eventId: $envelope->eventId(),
            occurredOn: $envelope->occurredOn()
        );
    }

    /**
     * @param array<string, string|object|null> $body
     */
    private function customerDeletedEvent(
        DomainEventEnvelope $envelope,
        array $body
    ): CustomerDeletedEvent {
        return new CustomerDeletedEvent(
            customerId: (string) $body['customer_id'],
            eventId: $envelope->eventId(),
            occurredOn: $envelope->occurredOn()
        );
    }

    /**
     * @param array<string, string|object|null> $body
     */
    private function customerStatusCreatedEvent(
        DomainEventEnvelope $envelope,
        array $body
    ): CustomerStatusCreatedEvent {
        return new CustomerStatusCreatedEvent(
            customerStatusId: (string) $body['customer_status_id'],
            customerStatusValue: (string) $body['customer_status_value'],
            eventId: $envelope->eventId(),
            occurredOn: $envelope->occurredOn()
        );
    }

    /**
     * @param array<string, string|object|null> $body
     */
    private function customerStatusUpdatedEvent(
        DomainEventEnvelope $envelope,
        array $body
    ): CustomerStatusUpdatedEvent {
        return new CustomerStatusUpdatedEvent(
            customerStatusId: (string) $body['customer_status_id'],
            currentValue: (string) $body['current_value'],
            previousValue: $this->nullableBodyString($body, 'previous_value'),
            eventId: $envelope->eventId(),
            occurredOn: $envelope->occurredOn()
        );
    }

    /**
     * @param array<string, string|object|null> $body
     */
    private function customerTypeCreatedEvent(
        DomainEventEnvelope $envelope,
        array $body
    ): CustomerTypeCreatedEvent {
        return new CustomerTypeCreatedEvent(
            customerTypeId: (string) $body['customer_type_id'],
            customerTypeValue: (string) $body['customer_type_value'],
            eventId: $envelope->eventId(),
            occurredOn: $envelope->occurredOn()
        );
    }

    /**
     * @param array<string, string|object|null> $body
     */
    private function customerTypeUpdatedEvent(
        DomainEventEnvelope $envelope,
        array $body
    ): CustomerTypeUpdatedEvent {
        return new CustomerTypeUpdatedEvent(
            customerTypeId: (string) $body['customer_type_id'],
            currentValue: (string) $body['current_value'],
            previousValue: $this->nullableBodyString($body, 'previous_value'),
            eventId: $envelope->eventId(),
            occurredOn: $envelope->occurredOn()
        );
    }

    /**
     * @param array<string, string|object|null> $body
     */
    private function nullableBodyString(array $body, string $key): ?string
    {
        return isset($body[$key]) ? (string) $body[$key] : null;
    }
}
