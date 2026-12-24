<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\EventListener;

use App\Shared\Application\Command\CacheInvalidationCommand;
use App\Shared\Application\CommandHandler\CacheInvalidationCommandHandler;
use App\Shared\Application\DTO\CacheChangeSet;
use App\Shared\Application\DTO\CacheInvalidationRule;
use App\Shared\Application\Factory\CacheChangeSetFactory;
use App\Shared\Infrastructure\Resolver\CacheInvalidationTagResolver;
use ArrayIterator;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * @psalm-suppress UnusedClass Wired through Doctrine ORM event listener tags.
 */
final class CacheInvalidationDoctrineEventListener
{
    /** @var ArrayIterator<int, CacheInvalidationCommand> */
    private ArrayIterator $pendingCommands;

    public function __construct(
        private readonly CacheInvalidationTagResolver $resolver,
        private readonly CacheInvalidationCommandHandler $handler,
        private readonly LoggerInterface $logger,
        private readonly CacheChangeSetFactory $changeSetFactory
    ) {
        $this->pendingCommands = new ArrayIterator();
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $this->pendingCommands = new ArrayIterator();

        $unitOfWork = $args->getObjectManager()->getUnitOfWork();

        $this->queueCreatedEntities($unitOfWork);
        $this->queueUpdatedEntities($unitOfWork);
        $this->queueDeletedEntities($unitOfWork);
    }

    /**
     * @psalm-suppress UnusedParam Signature required by Doctrine ORM.
     */
    public function postFlush(PostFlushEventArgs $args): void
    {
        $commands = $this->pendingCommands;
        $this->pendingCommands = new ArrayIterator();

        foreach ($commands as $command) {
            $this->handlePendingCommand($command);
        }
    }

    /**
     * @psalm-suppress MixedArgument Doctrine ORM returns managed entities as objects.
     */
    private function queueCreatedEntities(UnitOfWork $unitOfWork): void
    {
        $this->queueCreatedEntityBatch(
            $unitOfWork->getScheduledEntityInsertions()
        );
    }

    /**
     * @psalm-suppress MixedArgument Doctrine ORM returns managed entities as objects.
     */
    private function queueUpdatedEntities(UnitOfWork $unitOfWork): void
    {
        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            $this->queueEntityChange(
                $entity,
                CacheInvalidationRule::OPERATION_UPDATED,
                $this->changeSetFactory->fromDoctrineChangeSet(
                    $unitOfWork->getEntityChangeSet($entity)
                )
            );
        }
    }

    /**
     * @psalm-suppress MixedArgument Doctrine ORM returns managed entities as objects.
     */
    private function queueDeletedEntities(UnitOfWork $unitOfWork): void
    {
        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            $this->queueEntityChange(
                $entity,
                CacheInvalidationRule::OPERATION_DELETED,
                $this->changeSetFactory->empty()
            );
        }
    }

    private function queueEntityChange(
        object $entity,
        string $operation,
        CacheChangeSet $changeSet
    ): void {
        try {
            $command = $this->resolver->resolveForEntityChange(
                $entity,
                $operation,
                $changeSet
            );
        } catch (Throwable $e) {
            $this->logQueueFailure($entity, $operation, $e);

            return;
        }

        if (! $command instanceof CacheInvalidationCommand) {
            return;
        }

        $this->pendingCommands->append($command);
    }

    private function logQueueFailure(object $entity, string $operation, Throwable $e): void
    {
        $this->logger->warning('On-flush cache invalidation command resolution failed', [
            'operation' => 'cache.invalidation.error',
            'source' => 'orm_change_set',
            'cache_operation' => $operation,
            'entity_class' => $entity::class,
            'error' => $e->getMessage(),
            'exception' => $e,
        ]);
    }

    /**
     * @param iterable<object> $entities
     */
    private function queueCreatedEntityBatch(iterable $entities): void
    {
        foreach ($entities as $entity) {
            $this->queueEntityChange(
                $entity,
                CacheInvalidationRule::OPERATION_CREATED,
                $this->changeSetFactory->empty()
            );
        }
    }

    private function handlePendingCommand(CacheInvalidationCommand $command): void
    {
        try {
            $this->handler->__invoke($command);
        } catch (Throwable $e) {
            $this->logger->warning('Post-flush cache invalidation failed', [
                'operation' => 'cache.invalidation.error',
                'source' => 'orm_change_set',
                'dedupe_key' => $command->dedupeKey(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }
}
