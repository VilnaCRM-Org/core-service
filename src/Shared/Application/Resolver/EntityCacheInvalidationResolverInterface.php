<?php

declare(strict_types=1);

namespace App\Shared\Application\Resolver;

use App\Shared\Application\DTO\CacheChangeSet;
use App\Shared\Application\DTO\CacheInvalidationTagSet;
use App\Shared\Infrastructure\Collection\CacheRefreshCommandCollection;

interface EntityCacheInvalidationResolverInterface
{
    public function supports(object $entity, string $operation): bool;

    public function context(object $entity, string $operation): string;

    public function resolveTags(
        object $entity,
        string $operation,
        CacheChangeSet $changeSet
    ): CacheInvalidationTagSet;

    public function resolveRefreshCommands(
        object $entity,
        string $operation,
        CacheChangeSet $changeSet
    ): CacheRefreshCommandCollection;
}
