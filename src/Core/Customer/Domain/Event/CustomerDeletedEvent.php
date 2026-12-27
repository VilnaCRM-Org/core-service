<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Event;

use App\Shared\Domain\Bus\Event\DomainEvent;

/**
 * Customer Deleted Domain Event
 *
 * Published when a customer is deleted.
 * Triggers cache invalidation for the deleted customer.
 */
final class CustomerDeletedEvent extends DomainEvent
{
    public function __construct(
        private readonly string $customerId,
        ?string $eventId = null,
        ?string $occurredOn = null
    ) {
        parent::__construct(
            $eventId ?? $this->generateEventId(),
            $occurredOn
        );
    }

    public function eventName(): string
    {
        return 'customer.deleted';
    }

    /**
     * @return array<string, string>
     */
    public function toPrimitives(): array
    {
        return [
            'customer_id' => $this->customerId,
        ];
    }

    public function customerId(): string
    {
        return $this->customerId;
    }
}
