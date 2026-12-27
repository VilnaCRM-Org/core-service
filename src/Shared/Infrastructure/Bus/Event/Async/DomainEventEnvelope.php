<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Async;

/**
 * A domain event on its way through Messenger, with what the platform envelope says about it.
 *
 * DomainEventEnvelopeNormalizer gives it the form that other services read.
 */
final readonly class DomainEventEnvelope
{
    /**
     * @param array<string, string|object|null> $body
     */
    public function __construct(
        private string $eventId,
        private string $eventName,
        private string $occurredOn,
        private array $body,
        private ?string $tenantId = null,
        private ?string $actorId = null
    ) {
    }

    public function eventId(): string
    {
        return $this->eventId;
    }

    public function eventName(): string
    {
        return $this->eventName;
    }

    public function occurredOn(): string
    {
        return $this->occurredOn;
    }

    /**
     * @return array<string, string|object|null>
     */
    public function body(): array
    {
        return $this->body;
    }

    public function tenantId(): ?string
    {
        return $this->tenantId;
    }

    /**
     * The user whose request caused the event. A command of the console has none.
     */
    public function actorId(): ?string
    {
        return $this->actorId;
    }
}
