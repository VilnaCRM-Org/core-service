<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\EventListener\Stub;

use App\Shared\Application\DTO\CacheChangeSet;
use App\Shared\Application\DTO\CacheInvalidationTagSet;
use App\Shared\Application\Resolver\EntityCacheInvalidationResolverInterface;
use App\Shared\Infrastructure\Collection\CacheRefreshCommandCollection;

final class DoctrineListenerTestEntityCacheResolver implements
    EntityCacheInvalidationResolverInterface
{
    /** @var list<CacheChangeSet> */
    private array $changeSets = [];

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
        $this->changeSets[] = $changeSet;

        return new CacheInvalidationTagSet(
            'entity.' . spl_object_id($entity),
            'operation.' . $operation
        );
    }

    public function resolveRefreshCommands(
        object $entity,
        string $operation,
        CacheChangeSet $changeSet
    ): CacheRefreshCommandCollection {
        return new CacheRefreshCommandCollection();
    }

    /**
     * @return list<CacheChangeSet>
     */
    public function changeSets(): array
    {
        return $this->changeSets;
    }
}
