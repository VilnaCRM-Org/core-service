<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver;

use App\Shared\Application\Command\CacheRefreshCommand;
use App\Shared\Application\DTO\CacheChangeSet;
use App\Shared\Application\DTO\CacheFieldChange;
use App\Shared\Application\DTO\CacheInvalidationRule;
use App\Shared\Application\Factory\CacheInvalidationCommandFactory;
use App\Shared\Infrastructure\Resolver\CacheInvalidationTagResolver;
use App\Tests\Unit\Shared\Infrastructure\Resolver\Stub as ResolverStub;
use App\Tests\Unit\UnitTestCase;

final class CacheInvalidationTagResolverTest extends UnitTestCase
{
    public function testReturnsNullForUnsupportedEntity(): void
    {
        $resolver = new CacheInvalidationTagResolver([
            new ResolverStub\UnsupportedEntityCacheInvalidationResolver(),
        ], new CacheInvalidationCommandFactory());

        self::assertNull($resolver->resolveForEntityChange(
            new ResolverStub\CacheResolverTestEntity((string) $this->faker->ulid()),
            CacheInvalidationRule::OPERATION_UPDATED,
            new CacheChangeSet()
        ));
    }

    public function testDelegatesToSupportingResolverWithChangedFields(): void
    {
        $entity = new ResolverStub\CacheResolverTestEntity(
            (string) $this->faker->ulid()
        );
        $oldStatus = 'old-status';
        $newStatus = 'new-status';
        $operation = CacheInvalidationRule::OPERATION_UPDATED;
        $changeSet = new CacheChangeSet(
            new CacheFieldChange('status', $oldStatus, $newStatus)
        );
        $supportingResolver = new ResolverStub\ChangedFieldEntityCacheInvalidationResolver();
        $resolver = new CacheInvalidationTagResolver([
            new ResolverStub\UnsupportedEntityCacheInvalidationResolver(),
            $supportingResolver,
        ], new CacheInvalidationCommandFactory());

        $command = $resolver->resolveForEntityChange($entity, $operation, $changeSet);

        self::assertNotNull($command);
        self::assertSame('entity', $command->context());
        self::assertSame('orm_change_set', $command->source());
        self::assertSame($operation, $command->operation());
        $this->assertTags($command->tags(), $entity->id(), $oldStatus, $newStatus);

        $refreshCommands = iterator_to_array($command->refreshCommands());
        $this->assertRefreshCommand($refreshCommands, $entity->id(), $newStatus);
        self::assertSame($entity, $supportingResolver->entity());
        self::assertSame($operation, $supportingResolver->operation());
        self::assertSame($changeSet, $supportingResolver->changeSet());
    }

    private function assertTags(
        iterable $tags,
        string $entityId,
        string $oldStatus,
        string $newStatus
    ): void {
        self::assertSame([
            'entity.' . $entityId,
            'status.' . $oldStatus,
            'status.' . $newStatus,
        ], iterator_to_array($tags));
    }

    /**
     * @param list<CacheRefreshCommand> $refreshCommands
     */
    private function assertRefreshCommand(
        array $refreshCommands,
        string $entityId,
        string $newStatus
    ): void {
        self::assertCount(1, $refreshCommands);
        self::assertSame($entityId, $refreshCommands[0]->identifierValue());
        self::assertSame($newStatus, $refreshCommands[0]->sourceId());
    }
}
