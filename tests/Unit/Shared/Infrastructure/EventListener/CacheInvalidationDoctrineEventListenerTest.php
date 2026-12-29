<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\EventListener;

use App\Shared\Application\Command\CacheInvalidationCommand;
use App\Shared\Application\CommandHandler\CacheInvalidationCommandHandler;
use App\Shared\Application\DTO\CacheInvalidationRule;
use App\Shared\Application\Factory\CacheChangeSetFactory;
use App\Shared\Application\Factory\CacheInvalidationCommandFactory;
use App\Shared\Infrastructure\EventListener\CacheInvalidationDoctrineEventListener;
use App\Shared\Infrastructure\Resolver\CacheInvalidationTagResolver;
use App\Tests\Unit\Shared\Infrastructure\EventListener\Stub as ListenerStub;
use App\Tests\Unit\UnitTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class CacheInvalidationDoctrineEventListenerTest extends UnitTestCase
{
    private CacheInvalidationCommandHandler&MockObject $handler;
    private LoggerInterface&MockObject $logger;
    private ListenerStub\DoctrineListenerTestEntityCacheResolver $entityResolver;
    private CacheInvalidationDoctrineEventListener $listener;

    protected function setUp(): void
    {
        parent::setUp();

        $this->handler = $this->createMock(CacheInvalidationCommandHandler::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->entityResolver = new ListenerStub\DoctrineListenerTestEntityCacheResolver();
        $this->listener = new CacheInvalidationDoctrineEventListener(
            new CacheInvalidationTagResolver(
                [$this->entityResolver],
                new CacheInvalidationCommandFactory()
            ),
            $this->handler,
            $this->logger,
            new CacheChangeSetFactory()
        );
    }

    public function testOnFlushQueuesInsertUpdateAndDeleteCommandsUntilPostFlush(): void
    {
        $inserted = new \stdClass();
        $updated = new \stdClass();
        $deleted = new \stdClass();
        $manager = $this->entityManager([
            'insertions' => [$inserted],
            'updates' => [$updated],
            'deletions' => [$deleted],
            'changeSet' => ['email' => ['old@example.com', 'new@example.com']],
        ]);
        $commands = [];

        $this->handler
            ->expects($this->exactly(3))
            ->method('__invoke')
            ->willReturnCallback(
                static function (CacheInvalidationCommand $command) use (&$commands): void {
                    $commands[] = $command;
                }
            );

        $this->listener->onFlush(new OnFlushEventArgs($manager));
        $this->listener->postFlush(new PostFlushEventArgs($manager));

        $this->assertQueuedOperations($commands);
        self::assertCount(3, $this->entityResolver->changeSets());
        self::assertSame(
            'new@example.com',
            $this->entityResolver->changeSets()[1]->get('email')?->newValue()
        );
    }

    public function testPostFlushLogsAndContinuesWhenInvalidationHandlerFails(): void
    {
        $entity = new \stdClass();
        $manager = $this->entityManager([
            'insertions' => [$entity],
            'updates' => [],
            'deletions' => [],
            'changeSet' => [],
        ]);

        $this->handler
            ->expects($this->once())
            ->method('__invoke')
            ->willThrowException(new \RuntimeException('cache backend failed'));

        $this->logger
            ->expects($this->once())
            ->method('warning')
            ->with(
                'Post-flush cache invalidation failed',
                $this->callback($this->assertPostFlushFailureContext(...))
            );

        $this->listener->onFlush(new OnFlushEventArgs($manager));
        $this->listener->postFlush(new PostFlushEventArgs($manager));
    }

    public function testSkipsEntitiesWithoutResolvedInvalidationCommand(): void
    {
        $manager = $this->entityManager([
            'insertions' => [new \stdClass()],
            'updates' => [],
            'deletions' => [],
            'changeSet' => [],
        ]);
        $handler = $this->createMock(CacheInvalidationCommandHandler::class);
        $listener = new CacheInvalidationDoctrineEventListener(
            new CacheInvalidationTagResolver(
                [new ListenerStub\UnsupportedDoctrineListenerTestEntityCacheResolver()],
                new CacheInvalidationCommandFactory()
            ),
            $handler,
            $this->logger,
            new CacheChangeSetFactory()
        );

        $handler
            ->expects($this->never())
            ->method('__invoke');

        $listener->onFlush(new OnFlushEventArgs($manager));
        $listener->postFlush(new PostFlushEventArgs($manager));
    }

    public function testOnFlushLogsAndContinuesWhenResolverFails(): void
    {
        $manager = $this->entityManager([
            'insertions' => [new \stdClass()],
            'updates' => [],
            'deletions' => [],
            'changeSet' => [],
        ]);
        $handler = $this->createMock(CacheInvalidationCommandHandler::class);
        $listener = new CacheInvalidationDoctrineEventListener(
            new CacheInvalidationTagResolver(
                [new ListenerStub\ThrowingDoctrineListenerTestEntityCacheResolver()],
                new CacheInvalidationCommandFactory()
            ),
            $handler,
            $this->logger,
            new CacheChangeSetFactory()
        );

        $handler
            ->expects($this->never())
            ->method('__invoke');
        $this->logger
            ->expects($this->once())
            ->method('warning')
            ->with(
                'On-flush cache invalidation command resolution failed',
                $this->callback($this->assertOnFlushResolutionFailureContext(...))
            );

        $listener->onFlush(new OnFlushEventArgs($manager));
        $listener->postFlush(new PostFlushEventArgs($manager));
    }

    /**
     * @param array{
     *     insertions: list<object>,
     *     updates: list<object>,
     *     deletions: list<object>,
     *     changeSet: array<string, array{0: string|null, 1: string|null}>
     * } $scheduledEntities
     */
    private function entityManager(
        array $scheduledEntities
    ): EntityManagerInterface&MockObject {
        $unitOfWork = $this->createMock(UnitOfWork::class);
        $unitOfWork
            ->method('getScheduledEntityInsertions')
            ->willReturn($scheduledEntities['insertions']);
        $unitOfWork
            ->method('getScheduledEntityUpdates')
            ->willReturn($scheduledEntities['updates']);
        $unitOfWork
            ->method('getScheduledEntityDeletions')
            ->willReturn($scheduledEntities['deletions']);
        $unitOfWork
            ->method('getEntityChangeSet')
            ->willReturn($scheduledEntities['changeSet']);

        $manager = $this->createMock(EntityManagerInterface::class);
        $manager
            ->method('getUnitOfWork')
            ->willReturn($unitOfWork);

        return $manager;
    }

    /**
     * @param list<CacheInvalidationCommand> $commands
     */
    private function assertQueuedOperations(array $commands): void
    {
        self::assertSame([
            CacheInvalidationRule::OPERATION_CREATED,
            CacheInvalidationRule::OPERATION_UPDATED,
            CacheInvalidationRule::OPERATION_DELETED,
        ], array_map(
            static fn (CacheInvalidationCommand $command): string => $command->operation(),
            $commands
        ));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function assertPostFlushFailureContext(array $context): bool
    {
        return $context['operation'] === 'cache.invalidation.error'
            && $context['source'] === 'orm_change_set'
            && $context['exception']->getMessage() === 'cache backend failed'
            && ! isset($context['dedupe_key'])
            && $context['exception'] instanceof \Throwable;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function assertOnFlushResolutionFailureContext(array $context): bool
    {
        return $context['operation'] === 'cache.invalidation.error'
            && $context['source'] === 'orm_change_set'
            && $context['cache_operation'] === CacheInvalidationRule::OPERATION_CREATED
            && $context['entity_class'] === \stdClass::class
            && $context['exception']->getMessage() === 'resolver failed'
            && $context['exception'] instanceof \Throwable;
    }
}
