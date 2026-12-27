<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async\Stub;

use App\Core\Customer\Domain\Event\CustomerCreatedEvent;
use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Domain\Bus\Event\DomainEventSubscriberInterface;
use Throwable;

final readonly class ThrowingDomainEventSubscriber implements DomainEventSubscriberInterface
{
    public function __construct(private Throwable $throwable)
    {
    }

    public function __invoke(DomainEvent $_event): void
    {
        throw $this->throwable;
    }

    /**
     * @return array<class-string>
     */
    public function subscribedTo(): array
    {
        return [CustomerCreatedEvent::class];
    }
}
