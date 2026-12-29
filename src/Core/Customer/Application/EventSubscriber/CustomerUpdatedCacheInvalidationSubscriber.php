<?php

declare(strict_types=1);

namespace App\Core\Customer\Application\EventSubscriber;

use App\Core\Customer\Application\Factory\CustomerCacheRefreshCommandFactory;
use App\Core\Customer\Domain\Event\CustomerUpdatedEvent;
use App\Core\Customer\Infrastructure\Collection\CustomerCachePolicyCollection;
use App\Core\Customer\Infrastructure\Resolver\CustomerCacheInvalidationTagResolver;
use App\Shared\Application\Command\CacheInvalidationCommand;
use App\Shared\Application\CommandHandler\CacheInvalidationCommandHandler;
use App\Shared\Application\DTO\CacheInvalidationTagSet;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Customer Updated Event Cache Invalidation Subscriber
 *
 * Invalidates cache when a customer is updated.
 *
 * ARCHITECTURAL DECISION: Processed via async queue (ResilientAsyncEventBus)
 * This subscriber runs in Symfony Messenger workers. Cache failures are logged
 * locally and kept best effort so domain event processing can continue.
 * We follow AP from CAP theorem (Availability + Partition tolerance over Consistency).
 */
final readonly class CustomerUpdatedCacheInvalidationSubscriber implements
    CustomerCacheInvalidationSubscriberInterface
{
    public function __construct(
        private TagAwareCacheInterface $cache,
        private LoggerInterface $logger,
        private ?CustomerCacheInvalidationTagResolver $tagResolver = null,
        private ?CustomerCacheRefreshCommandFactory $refreshCommandFactory = null,
        private ?CacheInvalidationCommandHandler $invalidationHandler = null
    ) {
    }

    public function __invoke(CustomerUpdatedEvent $event): void
    {
        if ($this->tryInvalidateThroughHandler($event)) {
            return;
        }

        $this->tryInvalidateDirectly($event);
    }

    /**
     * @return array<class-string>
     */
    public function subscribedTo(): array
    {
        return [CustomerUpdatedEvent::class];
    }

    /**
     * @return array<string>
     */
    private function buildTagsToInvalidate(CustomerUpdatedEvent $event): array
    {
        return [
            'customer.' . $event->customerId(),
            'customer.collection',
        ];
    }

    private function logSuccess(CustomerUpdatedEvent $event): void
    {
        $this->logger->info('Cache invalidated after customer update', [
            'event_id' => $event->eventId(),
            'operation' => 'cache.invalidation',
            'reason' => 'customer_updated',
        ]);
    }

    private function logFailure(CustomerUpdatedEvent $event, ?\Throwable $error = null): void
    {
        $this->logger->warning('Cache invalidation failed after customer update', [
            'event_id' => $event->eventId(),
            'error_code' => 'cache_invalidation_failed',
            'operation' => 'cache.invalidation.error',
            'reason' => 'customer_updated',
            'exception' => $error,
        ]);
    }

    private function invalidateThroughHandler(CustomerUpdatedEvent $event): bool
    {
        $tagResolver = $this->tagResolver;
        $refreshCommandFactory = $this->refreshCommandFactory;
        $invalidationHandler = $this->invalidationHandler;

        if (
            ! $tagResolver instanceof CustomerCacheInvalidationTagResolver
            || ! $refreshCommandFactory instanceof CustomerCacheRefreshCommandFactory
            || ! $invalidationHandler instanceof CacheInvalidationCommandHandler
        ) {
            return false;
        }

        return $this->handleSharedInvalidationResult(
            $event,
            $invalidationHandler->tryHandle(new CacheInvalidationCommand(
                CustomerCachePolicyCollection::CONTEXT,
                'domain_event',
                'updated',
                $this->resolvedTagSet($event, $tagResolver),
                $refreshCommandFactory->createForUpdatedEvent($event)
            ))
        );
    }

    private function tryInvalidateThroughHandler(CustomerUpdatedEvent $event): bool
    {
        try {
            return $this->invalidateThroughHandler($event);
        } catch (\Throwable $e) {
            $this->logFailure($event, $e);

            return false;
        }
    }

    private function handleSharedInvalidationResult(
        CustomerUpdatedEvent $event,
        bool $handled
    ): bool {
        if (! $handled) {
            $this->logFailure($event);
        }

        return $handled;
    }

    private function resolvedTagSet(
        CustomerUpdatedEvent $event,
        CustomerCacheInvalidationTagResolver $tagResolver
    ): CacheInvalidationTagSet {
        $tags = $tagResolver->resolveForCustomerIdentifiers(
            $event->customerId(),
            null
        );

        return new CacheInvalidationTagSet(...iterator_to_array($tags));
    }

    private function invalidateDirectly(CustomerUpdatedEvent $event): void
    {
        if ($this->cache->invalidateTags($this->buildTagsToInvalidate($event)) !== true) {
            $this->logFailure($event);

            return;
        }

        $this->logSuccess($event);
    }

    private function tryInvalidateDirectly(CustomerUpdatedEvent $event): void
    {
        try {
            $this->invalidateDirectly($event);
        } catch (\Throwable $e) {
            $this->logFailure($event, $e);
        }
    }
}
