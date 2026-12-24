<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver\Stub;

use App\Shared\Application\Command\CacheRefreshCommand;
use App\Shared\Application\DTO\CacheChangeSet;
use App\Shared\Application\DTO\CacheInvalidationRule;
use App\Shared\Application\DTO\CacheInvalidationTagSet;
use App\Shared\Application\DTO\CacheRefreshPolicy;
use App\Shared\Application\Resolver\EntityCacheInvalidationResolverInterface;
use App\Shared\Infrastructure\Collection\CacheRefreshCommandCollection;

final class ChangedFieldEntityCacheInvalidationResolver implements
    EntityCacheInvalidationResolverInterface
{
    private ?object $entity = null;
    private ?string $operation = null;
    private ?CacheChangeSet $changeSet = null;

    public function supports(object $entity, string $operation): bool
    {
        return $entity instanceof CacheResolverTestEntity
            && $operation === CacheInvalidationRule::OPERATION_UPDATED;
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
        $this->record($entity, $operation, $changeSet);
        $statusChange = $changeSet->get('status');

        \assert($entity instanceof CacheResolverTestEntity);

        return new CacheInvalidationTagSet(
            'entity.' . $entity->id(),
            'status.' . $statusChange?->oldValue(),
            'status.' . $statusChange?->newValue()
        );
    }

    public function resolveRefreshCommands(
        object $entity,
        string $operation,
        CacheChangeSet $changeSet
    ): CacheRefreshCommandCollection {
        $this->record($entity, $operation, $changeSet);
        $statusChange = $changeSet->get('status');

        \assert($entity instanceof CacheResolverTestEntity);

        return new CacheRefreshCommandCollection(new CacheRefreshCommand(
            'entity',
            'detail',
            'entity_id',
            $entity->id(),
            CacheRefreshPolicy::SOURCE_REPOSITORY_REFRESH,
            'orm_change_set',
            (string) $statusChange?->newValue(),
            (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM)
        ));
    }

    public function entity(): ?object
    {
        return $this->entity;
    }

    public function operation(): ?string
    {
        return $this->operation;
    }

    public function changeSet(): ?CacheChangeSet
    {
        return $this->changeSet;
    }

    private function record(object $entity, string $operation, CacheChangeSet $changeSet): void
    {
        $this->entity = $entity;
        $this->operation = $operation;
        $this->changeSet = $changeSet;
    }
}
