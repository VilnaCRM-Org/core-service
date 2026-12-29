<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async;

use App\Shared\Application\Observability\Metric\MessagingDispatchFailureMetric;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelopeFactory;
use App\Shared\Infrastructure\Bus\Event\Async\ResilientAsyncEventDispatcher;
use App\Shared\Infrastructure\Observability\Factory\MessagingDispatchFailureMetricFactory;
use App\Shared\Infrastructure\Observability\Factory\MetricDimensionsFactory;
use App\Shared\Infrastructure\Resolver\ActorIdResolver;
use App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async\Stub\TestDomainEvent;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

final class ResilientAsyncEventDispatcherTest extends UnitTestCase
{
    private BusinessMetricsEmitterSpy $metricsEmitter;
    private MessagingDispatchFailureMetricFactory $metricFactory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->metricsEmitter = new BusinessMetricsEmitterSpy();
        $this->metricFactory = new MessagingDispatchFailureMetricFactory(new MetricDimensionsFactory());
    }

    public function testDispatchesEventToMessageBus(): void
    {
        $dispatchedMessages = [];
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->expects($this->once())
            ->method('dispatch')
            ->willReturnCallback(static function ($message) use (&$dispatchedMessages) {
                $dispatchedMessages[] = $message;

                return new Envelope($message);
            });

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            new NullLogger(),
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event = new TestDomainEvent('aggregate-123', 'event-456');
        $result = $dispatcher->dispatch($event);

        self::assertTrue($result);
        self::assertCount(1, $dispatchedMessages);
        self::assertSame('event-456', $dispatchedMessages[0]->eventId());
    }

    public function testReturnsTrueOnSuccessfulDispatch(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willReturnCallback(static fn ($message) => new Envelope($message));

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            new NullLogger(),
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event = new TestDomainEvent('aggregate-123', 'event-456');
        $result = $dispatcher->dispatch($event);

        self::assertTrue($result);
    }

    public function testReturnsFalseOnDispatchFailure(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willThrowException(new \RuntimeException('Broker unavailable'));

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            new NullLogger(),
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event = new TestDomainEvent('aggregate-123', 'event-456');
        $result = $dispatcher->dispatch($event);

        self::assertFalse($result);
    }

    public function testNeverThrowsExceptionOnFailure(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willThrowException(new \RuntimeException('Broker unavailable'));

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            new NullLogger(),
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event = new TestDomainEvent('aggregate-123', 'event-456');

        // Should not throw
        $dispatcher->dispatch($event);
        self::assertTrue(true);
    }

    public function testEmitsMetricOnDispatchFailure(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willThrowException(new \RuntimeException('Broker unavailable'));

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            new NullLogger(),
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event = new TestDomainEvent('aggregate-123', 'event-456');
        $dispatcher->dispatch($event);

        self::assertSame(1, $this->metricsEmitter->count());
        $emittedMetric = $this->metricsEmitter->emitted()->all()[0];
        self::assertInstanceOf(MessagingDispatchFailureMetric::class, $emittedMetric);
        self::assertSame('MessagingDispatchFailures', $emittedMetric->name());
    }

    public function testDispatchesMultipleEvents(): void
    {
        $dispatchCount = 0;
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willReturnCallback(static function ($message) use (&$dispatchCount) {
                $dispatchCount++;

                return new Envelope($message);
            });

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            new NullLogger(),
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event1 = new TestDomainEvent('aggregate-1', 'event-1');
        $event2 = new TestDomainEvent('aggregate-2', 'event-2');
        $result = $dispatcher->dispatch($event1, $event2);

        self::assertTrue($result);
        self::assertSame(2, $dispatchCount);
    }

    public function testReturnsFalseIfAnyEventFailsToDispatch(): void
    {
        $callCount = 0;
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willReturnCallback(static function ($message) use (&$callCount) {
                $callCount++;
                if ($callCount === 2) {
                    throw new \RuntimeException('Second event failed');
                }

                return new Envelope($message);
            });

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            new NullLogger(),
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event1 = new TestDomainEvent('aggregate-1', 'event-1');
        $event2 = new TestDomainEvent('aggregate-2', 'event-2');
        $result = $dispatcher->dispatch($event1, $event2);

        self::assertFalse($result);
        self::assertSame(1, $this->metricsEmitter->count());
    }

    public function testContinuesWhenMetricEmissionFails(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willThrowException(new \RuntimeException('Broker unavailable'));

        $this->metricsEmitter->failOnNextCall();

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            new NullLogger(),
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event = new TestDomainEvent('aggregate-123', 'event-456');

        // Should not throw even when metric emission fails
        $result = $dispatcher->dispatch($event);
        self::assertFalse($result);
    }

    public function testLogsDebugMessageOnSuccessfulDispatch(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willReturnCallback(static fn ($message) => new Envelope($message));

        $capturedContext = [];
        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->method('debug')
            ->willReturnCallback(static function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'Domain event dispatched to async queue') {
                    $capturedContext = $context;
                }
            });

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            $logger,
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event = new TestDomainEvent('aggregate-123', 'event-456');
        $dispatcher->dispatch($event);

        self::assertSame($event->eventId(), $capturedContext['event_id']);
        self::assertSame(TestDomainEvent::class, $capturedContext['event_type']);
        self::assertSame($event->eventName(), $capturedContext['event_name']);
    }

    public function testLogsErrorWithContextOnDispatchFailure(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willThrowException(new \RuntimeException('Broker unavailable'));

        $capturedContext = [];
        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->method('error')
            ->willReturnCallback(static function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'Failed to dispatch domain event to async queue') {
                    $capturedContext = $context;
                }
            });

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            $logger,
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event = new TestDomainEvent('aggregate-123', 'event-456');
        $dispatcher->dispatch($event);

        self::assertSame($event->eventId(), $capturedContext['event_id']);
        self::assertSame(TestDomainEvent::class, $capturedContext['event_type']);
        self::assertSame($event->eventName(), $capturedContext['event_name']);
        self::assertSame('Broker unavailable', $capturedContext['exception']->getMessage());
        self::assertSame('event_not_dispatched', $capturedContext['error_code']);
        self::assertSame(\RuntimeException::class, $capturedContext['exception']::class);
    }

    public function testLogsWarningWhenMetricEmissionFails(): void
    {
        $messageBus = $this->createMock(MessageBusInterface::class);
        $messageBus->method('dispatch')
            ->willThrowException(new \RuntimeException('Broker unavailable'));

        $this->metricsEmitter->failOnNextCall();

        $capturedContext = [];
        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->method('warning')
            ->willReturnCallback(static function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'Failed to emit message dispatch failure metric') {
                    $capturedContext = $context;
                }
            });

        $dispatcher = new ResilientAsyncEventDispatcher(
            $messageBus,
            $this->envelopeFactory(),
            $logger,
            $this->metricsEmitter,
            $this->metricFactory
        );

        $event = new TestDomainEvent('aggregate-123', 'event-456');
        $dispatcher->dispatch($event);

        self::assertSame('Metric emission failed', $capturedContext['exception']->getMessage());
        self::assertSame('metric_failed', $capturedContext['error_code']);
    }

    private function envelopeFactory(): DomainEventEnvelopeFactory
    {
        $tenants = $this->createMock(TenantIdResolverInterface::class);
        $tenants->method('resolve')->willReturn(new TenantId('01JKX8XGHV0000000000000000'));

        return new DomainEventEnvelopeFactory($tenants, new ActorIdResolver(new TokenStorage()));
    }
}
