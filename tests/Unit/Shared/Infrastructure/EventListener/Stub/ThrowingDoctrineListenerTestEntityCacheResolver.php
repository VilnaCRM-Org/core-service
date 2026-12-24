<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\EventListener\Stub;

use App\Shared\Application\DTO\CacheChangeSet;
use App\Shared\Application\DTO\CacheInvalidationTagSet;
use App\Shared\Application\Resolver\EntityCacheInvalidationResolverInterface;
use App\Shared\Infrastructure\Collection\CacheRefreshCommandCollection;

final class ThrowingDoctrineListenerTestEntityCacheResolver implements
    EntityCacheInvalidationResolverInterface
{
    public function supports(object $entity, string $operation): bool
    {
        return true;
    }

    public function context(object $entity, string $operation): string
    {
        return 'entity';
    }

    public function resolveTags(
        object $entity,
        string $operation,
        CacheChangeSet $changeSet
    ): CacheInvalidationTagSet {
        throw new \RuntimeException('resolver failed');
    }

    public function resolveRefreshCommands(
        object $entity,
        string $operation,
        CacheChangeSet $changeSet
    ): CacheRefreshCommandCollection {
        throw new \LogicException('Resolver failed before commands are resolved.');
    }
}
