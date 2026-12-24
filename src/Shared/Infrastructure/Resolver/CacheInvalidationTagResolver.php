<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Application\Command\CacheInvalidationCommand;
use App\Shared\Application\DTO\CacheChangeSet;
use App\Shared\Application\Factory\CacheInvalidationCommandFactory;
use App\Shared\Application\Resolver\EntityCacheInvalidationResolverInterface;

final readonly class CacheInvalidationTagResolver
{
    /**
     * @param iterable<EntityCacheInvalidationResolverInterface> $resolvers
     */
    public function __construct(
        private iterable $resolvers,
        private CacheInvalidationCommandFactory $commandFactory
    ) {
    }

    public function resolveForEntityChange(
        object $entity,
        string $operation,
        CacheChangeSet $changeSet
    ): ?CacheInvalidationCommand {
        foreach ($this->resolvers as $resolver) {
            if (! $resolver->supports($entity, $operation)) {
                continue;
            }

            return $this->commandFactory->create(
                $resolver->context($entity, $operation),
                'orm_change_set',
                $operation,
                $resolver->resolveTags($entity, $operation, $changeSet),
                $resolver->resolveRefreshCommands($entity, $operation, $changeSet)
            );
        }

        return null;
    }
}
