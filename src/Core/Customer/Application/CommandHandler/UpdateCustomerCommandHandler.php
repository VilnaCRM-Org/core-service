<?php

declare(strict_types=1);

namespace App\Core\Customer\Application\CommandHandler;

use App\Core\Customer\Application\Command\UpdateCustomerCommand;
use App\Core\Customer\Domain\Event\CustomerUpdatedEvent;
use App\Core\Customer\Domain\Repository\CustomerRepositoryInterface;
use App\Shared\Domain\Bus\Command\CommandHandlerInterface;
use App\Shared\Domain\Bus\Event\EventBusInterface;

/**
 * Update Customer Command Handler
 *
 * Responsibilities:
 * - Update customer in database
 * - Publish CustomerUpdatedEvent for cache invalidation
 */
final readonly class UpdateCustomerCommandHandler implements
    CommandHandlerInterface
{
    public function __construct(
        private CustomerRepositoryInterface $repository,
        private EventBusInterface $eventBus,
    ) {
    }

    public function __invoke(UpdateCustomerCommand $command): void
    {
        $customer = $command->customer;

        $customer->update($command->updateData);
        $this->repository->save($customer);

        // Publish domain event for cache invalidation
        $this->eventBus->publish(
            new CustomerUpdatedEvent(customerId: $customer->getUlid())
        );
    }
}
