<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\EventListener\Stub;

use App\Shared\Application\DTO\CacheChangeSet;
use App\Shared\Application\DTO\CacheInvalidationTagSet;
use App\Shared\Application\Resolver\EntityCacheInvalidationResolverInterface;
use App\Shared\Infrastructure\Collection\CacheRefreshCommandCollection;

final class UnsupportedDoctrineListenerTestEntityCacheResolver implements
    EntityCacheInvalidationResolverInterface
{
    public function supports(object $entity, string $operation): bool
    {
        return false;
    }

    public function context(object $entity, string $operation): string
    {
        throw new \LogicException('Unsupported resolver must not resolve context.');
    }

    public function resolveTags(
        object $entity,
        string $operation,
        CacheChangeSet $changeSet
    ): CacheInvalidationTagSet {
        throw new \LogicException('Unsupported resolver must not resolve tags.');
    }

    public function resolveRefreshCommands(
        object $entity,
        string $operation,
        CacheChangeSet $changeSet
    ): CacheRefreshCommandCollection {
        throw new \LogicException('Unsupported resolver must not resolve commands.');
    }
}
