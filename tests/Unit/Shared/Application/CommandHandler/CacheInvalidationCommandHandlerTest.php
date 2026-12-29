<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\CommandHandler;

use App\Shared\Application\Command\CacheInvalidationCommand;
use App\Shared\Application\Command\CacheRefreshCommand;
use App\Shared\Application\CommandHandler\CacheInvalidationCommandHandler;
use App\Shared\Application\DTO\CacheInvalidationTagSet;
use App\Shared\Application\DTO\CacheRefreshPolicy;
use App\Shared\Application\Observability\Factory\CacheRefreshMetricFactory;
use App\Shared\Application\Observability\Metric\CacheRefreshScheduledMetric;
use App\Shared\Application\Observability\Metric\ValueObject\MetricDimension;
use App\Shared\Application\Resolver\CachePoolResolverInterface;
use App\Shared\Infrastructure\Collection\CacheRefreshCommandCollection;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

final class CacheInvalidationCommandHandlerTest extends UnitTestCase
{
    private TagAwareCacheInterface&MockObject $cache;
    private CachePoolResolverInterface&MockObject $cachePoolResolver;
    private MessageBusInterface&MockObject $messageBus;
    private LoggerInterface&MockObject $logger;
    private BusinessMetricsEmitterSpy $metricsEmitter;
    private CacheInvalidationCommandHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cache = $this->createMock(TagAwareCacheInterface::class);
        $this->cachePoolResolver = $this->createMock(CachePoolResolverInterface::class);
        $this->messageBus = $this->createMock(MessageBusInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->metricsEmitter = new BusinessMetricsEmitterSpy();
        $this->handler = new CacheInvalidationCommandHandler(
            $this->cachePoolResolver,
            $this->messageBus,
            $this->logger,
            $this->metricsEmitter,
            new CacheRefreshMetricFactory()
        );
    }

    public function testInvalidatesTagsDispatchesRefreshCommandsAndEmitsScheduledMetrics(): void
    {
        $context = $this->faker->word();
        $family = $this->faker->word();
        $refreshSource = CacheRefreshPolicy::SOURCE_REPOSITORY_REFRESH;
        $refreshCommand = $this->refreshCommand($context, $family, $refreshSource);
        $invalidateOnlyCommand = $this->refreshCommand(
            $context,
            $family,
            CacheRefreshPolicy::SOURCE_INVALIDATE_ONLY
        );
        $tags = ['cache.first', 'cache.second'];
        $command = new CacheInvalidationCommand(
            $context,
            $this->faker->word(),
            $this->faker->word(),
            new CacheInvalidationTagSet(...$tags),
            new CacheRefreshCommandCollection($invalidateOnlyCommand, $refreshCommand)
        );

        $this->expectTagInvalidation($tags, true, $context);
        $this->expectRefreshDispatch($refreshCommand);
        $this->logger->expects($this->never())->method('warning');

        self::assertTrue($this->handler->tryHandle($command));

        $this->assertScheduledMetric($context, $family, $refreshSource);
    }

    public function testEmptyTagsSkipCacheInvalidationButStillDispatchRefreshCommands(): void
    {
        $refreshCommand = $this->refreshCommand(
            $this->faker->word(),
            $this->faker->word(),
            CacheRefreshPolicy::SOURCE_EVENT_SNAPSHOT
        );
        $command = new CacheInvalidationCommand(
            $this->faker->word(),
            $this->faker->word(),
            $this->faker->word(),
            new CacheInvalidationTagSet(),
            new CacheRefreshCommandCollection($refreshCommand)
        );

        $this->cache->expects($this->never())->method('invalidateTags');
        $this->cachePoolResolver->expects($this->never())->method('resolve');
        $this->expectRefreshDispatch($refreshCommand);

        self::assertTrue($this->handler->tryHandle($command));

        self::assertSame(1, $this->metricsEmitter->count());
    }

    public function testLogsWarningWhenTagInvalidationReturnsFalse(): void
    {
        $command = $this->invalidationCommandWithTags('customer.1');

        $this->expectTagInvalidation(['customer.1'], false);
        $this->expectInvalidationWarning('Cache invalidation returned false', $command);

        self::assertFalse($this->handler->tryHandle($command));
    }

    public function testLogsWarningWhenTagInvalidationThrows(): void
    {
        $command = $this->invalidationCommandWithTags('customer.1');

        $this->cachePoolResolver
            ->expects($this->once())
            ->method('resolve')
            ->with('customer')
            ->willReturn($this->cache);

        $this->cache
            ->expects($this->once())
            ->method('invalidateTags')
            ->willThrowException(new \RuntimeException('redis unavailable'));

        $this->expectInvalidationWarning(
            'Cache invalidation failed',
            $command,
            'redis unavailable'
        );

        ($this->handler)($command);
    }

    public function testLogsWarningWhenRefreshSchedulingThrows(): void
    {
        $refreshCommand = $this->refreshCommand(
            'customer',
            'detail',
            CacheRefreshPolicy::SOURCE_REPOSITORY_REFRESH
        );
        $command = $this->invalidationCommandWithRefresh($refreshCommand);

        $this->messageBus
            ->expects($this->once())
            ->method('dispatch')
            ->with($refreshCommand)
            ->willThrowException(new \RuntimeException('broker unavailable'));

        $this->expectScheduleWarning($refreshCommand, 'broker unavailable');

        ($this->handler)($command);
    }

    public function testLogsWarningWhenScheduledMetricEmissionThrows(): void
    {
        $refreshCommand = $this->refreshCommand(
            'customer',
            'detail',
            CacheRefreshPolicy::SOURCE_REPOSITORY_REFRESH
        );
        $command = $this->invalidationCommandWithRefresh($refreshCommand);
        $this->metricsEmitter->failOnNextCall();

        $this->messageBus
            ->expects($this->once())
            ->method('dispatch')
            ->with($refreshCommand)
            ->willReturn(new Envelope($refreshCommand));

        $this->expectMetricScheduleWarning();

        ($this->handler)($command);
    }

    private function refreshCommand(
        string $context,
        string $family,
        string $refreshSource
    ): CacheRefreshCommand {
        return new CacheRefreshCommand(
            $context,
            $family,
            $this->faker->word(),
            (string) $this->faker->ulid(),
            $refreshSource,
            $this->faker->word(),
            (string) $this->faker->ulid(),
            (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM)
        );
    }

    private function invalidationCommandWithTags(string ...$tags): CacheInvalidationCommand
    {
        return new CacheInvalidationCommand(
            'customer',
            'domain_event',
            'updated',
            new CacheInvalidationTagSet(...$tags),
            new CacheRefreshCommandCollection()
        );
    }

    private function invalidationCommandWithRefresh(
        CacheRefreshCommand $refreshCommand
    ): CacheInvalidationCommand {
        return new CacheInvalidationCommand(
            'customer',
            'domain_event',
            'updated',
            new CacheInvalidationTagSet(),
            new CacheRefreshCommandCollection($refreshCommand)
        );
    }

    /**
     * @param list<string> $tags
     */
    private function expectTagInvalidation(
        array $tags,
        bool $result,
        string $context = 'customer'
    ): void {
        $this->cachePoolResolver
            ->expects($this->once())
            ->method('resolve')
            ->with($context)
            ->willReturn($this->cache);

        $this->cache
            ->expects($this->once())
            ->method('invalidateTags')
            ->with($tags)
            ->willReturn($result);
    }

    private function expectRefreshDispatch(CacheRefreshCommand $command): void
    {
        $this->messageBus
            ->expects($this->once())
            ->method('dispatch')
            ->with($command)
            ->willReturn(new Envelope($command));
    }

    private function assertScheduledMetric(
        string $context,
        string $family,
        string $refreshSource
    ): void {
        self::assertSame(1, $this->metricsEmitter->count());
        $metric = $this->metricsEmitter->emitted()->all()[0];
        self::assertInstanceOf(CacheRefreshScheduledMetric::class, $metric);
        $this->metricsEmitter->assertEmittedWithDimensions(
            'CacheRefreshScheduled',
            new MetricDimension('Context', $context),
            new MetricDimension('Family', $family),
            new MetricDimension('Source', $refreshSource),
            new MetricDimension('Result', 'scheduled')
        );
    }

    private function expectInvalidationWarning(
        string $message,
        CacheInvalidationCommand $command,
        ?string $error = null
    ): void {
        $this->logger
            ->expects($this->once())
            ->method('warning')
            ->with(
                $message,
                $this->callback(
                    fn (array $context): bool => $this->assertInvalidationContext(
                        $context,
                        $command,
                        $error
                    )
                )
            );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function assertInvalidationContext(
        array $context,
        CacheInvalidationCommand $command,
        ?string $error
    ): bool {
        self::assertSame('cache.invalidation.error', $context['operation']);
        self::assertSame(
            $error === null ? 'cache_invalidation_refused' : 'cache_invalidation_failed',
            $context['error_code']
        );
        self::assertSame('customer', $context['context']);
        self::assertSame('domain_event', $context['source']);
        self::assertArrayNotHasKey('dedupe_key', $context);
        self::assertSame($error, ($context['exception'] ?? null)?->getMessage());
        if ($error !== null) {
            self::assertInstanceOf(\Throwable::class, $context['exception']);
        }

        return true;
    }

    private function expectScheduleWarning(CacheRefreshCommand $command, string $error): void
    {
        $this->logger
            ->expects($this->once())
            ->method('warning')
            ->with(
                'Cache refresh scheduling failed',
                $this->callback(fn (array $context): bool => $this->assertScheduleContext(
                    $context,
                    $command,
                    $error
                ))
            );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function assertScheduleContext(
        array $context,
        CacheRefreshCommand $command,
        string $error
    ): bool {
        self::assertSame('cache.refresh.schedule_error', $context['operation']);
        self::assertSame('cache_refresh_not_scheduled', $context['error_code']);
        self::assertSame('customer', $context['context']);
        self::assertSame('detail', $context['family']);
        self::assertArrayNotHasKey('dedupe_key', $context);
        self::assertSame($error, $context['exception']->getMessage());
        self::assertInstanceOf(\Throwable::class, $context['exception']);

        return true;
    }

    private function expectMetricScheduleWarning(): void
    {
        $this->logger
            ->expects($this->once())
            ->method('warning')
            ->with(
                'Cache refresh scheduling failed',
                $this->callback(fn (array $context): bool => $this->assertMetricContext($context))
            );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function assertMetricContext(array $context): bool
    {
        self::assertSame('cache.refresh.schedule_error', $context['operation']);
        self::assertSame('cache_refresh_not_scheduled', $context['error_code']);
        self::assertArrayNotHasKey('dedupe_key', $context);
        self::assertSame('Metric emission failed', $context['exception']->getMessage());
        self::assertInstanceOf(\Throwable::class, $context['exception']);

        return true;
    }
}
