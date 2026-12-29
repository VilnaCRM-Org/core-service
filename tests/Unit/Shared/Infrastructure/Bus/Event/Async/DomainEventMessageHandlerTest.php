<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async;

use App\Core\Customer\Domain\Event\CustomerCreatedEvent;
use App\Core\Customer\Domain\Event\CustomerDeletedEvent;
use App\Shared\Application\Bus\Event\IdempotentExecutorInterface;
use App\Shared\Application\Exception\DomainEventSubscribersFailedException;
use App\Shared\Application\Exception\MessageInProgressException;
use App\Shared\Application\Observability\Metric\EventSubscriberFailureMetric;
use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Domain\Bus\Event\DomainEventSubscriberInterface;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventFactory;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventMessageHandler;
use App\Shared\Infrastructure\Observability\Factory\EventSubscriberFailureMetricFactory;
use App\Shared\Infrastructure\Observability\Factory\MetricDimensionsFactory;
use App\Shared\Infrastructure\Resolver\PermanentFailureResolver;
use App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async\Stub\TestDomainEventSubscriber;
use App\Tests\Unit\Shared\Infrastructure\Bus\Event\Async\Stub\ThrowingDomainEventSubscriber;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class DomainEventMessageHandlerTest extends UnitTestCase
{
    private BusinessMetricsEmitterSpy $metricsEmitter;
    private EventSubscriberFailureMetricFactory $metricFactory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->metricsEmitter = new BusinessMetricsEmitterSpy();
        $this->metricFactory = new EventSubscriberFailureMetricFactory(new MetricDimensionsFactory());
    }

    public function testExecutesSubscriberForMatchingEvent(): void
    {
        $subscriber = new TestDomainEventSubscriber();
        $handler = $this->handler([$subscriber], new NullLogger());

        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $handler($envelope);

        self::assertCount(1, $subscriber->handled());
        self::assertSame('event-456', $subscriber->handled()[0]->eventId());
    }

    public function testDoesNotExecuteSubscriberForNonMatchingEvent(): void
    {
        $subscriber = new TestDomainEventSubscriber();
        $handler = $this->handler([$subscriber], new NullLogger());

        // Create envelope with CustomerDeletedEvent which TestDomainEventSubscriber doesn't subscribe to
        $otherEvent = new CustomerDeletedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($otherEvent);

        $handler($envelope);

        // TestDomainEventSubscriber only subscribes to CustomerCreatedEvent, not CustomerDeletedEvent
        self::assertCount(0, $subscriber->handled());
    }

    public function testReportsTheFailureAfterEverySubscriberRan(): void
    {
        $failingSubscriber = new TestDomainEventSubscriber();
        $failingSubscriber->failOnNextCall();

        $successSubscriber = new TestDomainEventSubscriber();

        $handler = $this->handler([$failingSubscriber, $successSubscriber], new NullLogger());

        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $failure = $this->failureOf($handler, $envelope);
        self::assertFalse($failure->isPermanent());

        // First subscriber failed, but second should still be executed
        self::assertCount(0, $failingSubscriber->handled());
        self::assertCount(1, $successSubscriber->handled());
    }

    public function testEmitsMetricOnSubscriberFailure(): void
    {
        $subscriber = new TestDomainEventSubscriber();
        $subscriber->failOnNextCall();

        $handler = $this->handler([$subscriber], new NullLogger());

        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $failure = $this->failureOf($handler, $envelope);
        self::assertFalse($failure->isPermanent());

        self::assertSame(1, $this->metricsEmitter->count());
        $emittedMetric = $this->metricsEmitter->emitted()->all()[0];
        self::assertInstanceOf(EventSubscriberFailureMetric::class, $emittedMetric);
        self::assertSame('EventSubscriberFailures', $emittedMetric->name());
    }

    public function testReportNamesTheSubscriberAndKeepsTheCause(): void
    {
        $subscriber = new TestDomainEventSubscriber();
        $subscriber->failOnNextCall();

        $handler = $this->handler([$subscriber], new NullLogger());

        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $failure = $this->failureOf($handler, $envelope);
        self::assertFalse($failure->isPermanent());
        self::assertSame(
            sprintf('Domain event subscribers failed: %s.', TestDomainEventSubscriber::class),
            $failure->getMessage()
        );
        self::assertSame('Subscriber failed', $failure->getPrevious()?->getMessage());
    }

    public function testExecutesMultipleSubscribersForSameEvent(): void
    {
        $subscriber1 = new TestDomainEventSubscriber();
        $subscriber2 = new TestDomainEventSubscriber();

        $handler = $this->handler([$subscriber1, $subscriber2], new NullLogger());

        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $handler($envelope);

        self::assertCount(1, $subscriber1->handled());
        self::assertCount(1, $subscriber2->handled());
    }

    public function testEmitsMetricForEachFailingSubscriber(): void
    {
        $subscriber1 = new TestDomainEventSubscriber();
        $subscriber1->failOnNextCall();
        $subscriber2 = new TestDomainEventSubscriber();
        $subscriber2->failOnNextCall();

        $handler = $this->handler([$subscriber1, $subscriber2], new NullLogger());

        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $failure = $this->failureOf($handler, $envelope);
        self::assertFalse($failure->isPermanent());

        self::assertSame(2, $this->metricsEmitter->count());
    }

    public function testReportsTheFailureAlsoWhenMetricEmissionFails(): void
    {
        $subscriber = new TestDomainEventSubscriber();
        $subscriber->failOnNextCall();

        $this->metricsEmitter->failOnNextCall();

        $handler = $this->handler([$subscriber], new NullLogger());

        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $failure = $this->failureOf($handler, $envelope);
        self::assertFalse($failure->isPermanent());
    }

    public function testLogsDebugMessageWithEventContext(): void
    {
        $subscriber = new TestDomainEventSubscriber();
        $capturedContext = [];

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->method('debug')
            ->willReturnCallback(static function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'Processing domain event from queue') {
                    $capturedContext = $context;
                }
            });

        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $handler = $this->handler([$subscriber], $logger);

        $handler($envelope);

        self::assertSame($event->eventId(), $capturedContext['event_id']);
        self::assertSame(CustomerCreatedEvent::class, $capturedContext['event_type']);
        self::assertSame($event->eventName(), $capturedContext['event_name']);
    }

    public function testContinuesToNextSubscriberWhenFirstDoesNotMatch(): void
    {
        // OtherDomainEventSubscriber only subscribes to OtherDomainEvent
        $nonMatchingSubscriber = new Stub\OtherDomainEventSubscriber();
        // TestDomainEventSubscriber subscribes to TestDomainEvent
        $matchingSubscriber = new TestDomainEventSubscriber();

        $handler = $this->handler([$nonMatchingSubscriber, $matchingSubscriber], new NullLogger());

        // Send TestDomainEvent - first subscriber doesn't match, second does
        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $handler($envelope);

        // The loop must CONTINUE (not break) to reach the matching subscriber
        self::assertCount(0, $nonMatchingSubscriber->handled());
        self::assertCount(1, $matchingSubscriber->handled());
        self::assertSame('event-456', $matchingSubscriber->handled()[0]->eventId());
    }

    public function testLogsSubscriberExecutionWithContext(): void
    {
        $subscriber = new TestDomainEventSubscriber();
        $capturedContext = [];

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->method('debug')
            ->willReturnCallback(static function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'Subscriber executed successfully') {
                    $capturedContext = $context;
                }
            });

        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $handler = $this->handler([$subscriber], $logger);

        $handler($envelope);

        self::assertSame(TestDomainEventSubscriber::class, $capturedContext['subscriber']);
        self::assertSame($event->eventId(), $capturedContext['event_id']);
    }

    public function testLogsErrorWithFullContextOnSubscriberFailure(): void
    {
        $subscriber = new TestDomainEventSubscriber();
        $subscriber->failOnNextCall();
        $capturedContext = [];

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->method('error')
            ->willReturnCallback(static function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'Domain event subscriber execution failed in worker') {
                    $capturedContext = $context;
                }
            });
        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $handler = $this->handler([$subscriber], $logger);

        $failure = $this->failureOf($handler, $envelope);
        self::assertFalse($failure->isPermanent());

        self::assertSame(TestDomainEventSubscriber::class, $capturedContext['subscriber']);
        self::assertSame($event->eventId(), $capturedContext['event_id']);
        self::assertSame(CustomerCreatedEvent::class, $capturedContext['event_type']);
        self::assertSame($event->eventName(), $capturedContext['event_name']);
        self::assertSame('Subscriber failed', $capturedContext['exception']->getMessage());
        self::assertSame('event_subscriber_failed', $capturedContext['error_code']);
        self::assertSame(\RuntimeException::class, $capturedContext['exception']::class);
    }

    public function testLogsWarningWithContextWhenMetricEmissionFails(): void
    {
        $subscriber = new TestDomainEventSubscriber();
        $subscriber->failOnNextCall();
        $this->metricsEmitter->failOnNextCall();
        $capturedContext = [];

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->method('warning')
            ->willReturnCallback(static function (string $message, array $context) use (&$capturedContext): void {
                if ($message === 'Failed to emit subscriber failure metric') {
                    $capturedContext = $context;
                }
            });
        $event = new CustomerCreatedEvent('aggregate-123', 'event-456');
        $envelope = $this->envelopeFrom($event);

        $handler = $this->handler([$subscriber], $logger);

        $failure = $this->failureOf($handler, $envelope);
        self::assertFalse($failure->isPermanent());

        self::assertSame('Metric emission failed', $capturedContext['exception']->getMessage());
        self::assertSame('metric_failed', $capturedContext['error_code']);
    }

    public function testFailureIsPermanentWhenNoSubscriberCanSucceedLater(): void
    {
        $handler = $this->handler(
            [$this->subscriberThatThrows(new \DomainException('never'))],
            new NullLogger()
        );

        $failure = $this->failureOf($handler, $this->envelopeFrom(new CustomerCreatedEvent('a', 'e')));

        self::assertTrue($failure->isPermanent());
        self::assertSame('never', $failure->getPrevious()?->getMessage());
    }

    public function testOneFailureThatCanSucceedLaterMakesTheEventRetryable(): void
    {
        $later = new TestDomainEventSubscriber();
        $later->failOnNextCall();
        $handler = $this->handler(
            [$this->subscriberThatThrows(new \DomainException('never')), $later],
            new NullLogger()
        );

        $failure = $this->failureOf($handler, $this->envelopeFrom(new CustomerCreatedEvent('a', 'e')));

        self::assertFalse($failure->isPermanent());
        self::assertSame('Subscriber failed', $failure->getPrevious()?->getMessage());
    }

    public function testMessageInProgressIsRetriedButIsNoSubscriberFailure(): void
    {
        $executor = $this->createMock(IdempotentExecutorInterface::class);
        $executor->method('execute')->willThrowException(new MessageInProgressException());
        $handler = $this->handler([new TestDomainEventSubscriber()], new NullLogger(), $executor);

        $failure = $this->failureOf($handler, $this->envelopeFrom(new CustomerCreatedEvent('a', 'e')));

        self::assertFalse($failure->isPermanent());
        self::assertSame(0, $this->metricsEmitter->count());
    }

    public function testClaimsEachEventForEachSubscriber(): void
    {
        $executor = $this->createMock(IdempotentExecutorInterface::class);
        $executor->expects(self::once())->method('execute')
            ->with('event-456', TestDomainEventSubscriber::class, self::callback(is_callable(...)));
        $subscriber = new TestDomainEventSubscriber();
        $handler = $this->handler([$subscriber], new NullLogger(), $executor);

        $handler($this->envelopeFrom(new CustomerCreatedEvent('aggregate-123', 'event-456')));

        self::assertCount(0, $subscriber->handled());
    }

    /**
     * @param array<DomainEventSubscriberInterface> $subscribers
     */
    private function handler(
        array $subscribers,
        LoggerInterface $logger,
        ?IdempotentExecutorInterface $executor = null
    ): DomainEventMessageHandler {
        if ($executor === null) {
            $executor = $this->createMock(IdempotentExecutorInterface::class);
            $executor->method('execute')->willReturnCallback(
                static function (string $_id, string $_handler, callable $effect): void {
                    $effect();
                }
            );
        }

        return new DomainEventMessageHandler(
            $subscribers,
            $logger,
            $this->metricsEmitter,
            $this->metricFactory,
            new DomainEventFactory(),
            $executor,
            new PermanentFailureResolver()
        );
    }

    private function failureOf(
        DomainEventMessageHandler $handler,
        DomainEventEnvelope $envelope
    ): DomainEventSubscribersFailedException {
        try {
            $handler($envelope);
        } catch (DomainEventSubscribersFailedException $exception) {
            return $exception;
        }

        self::fail('The handler did not report the failed subscriber.');
    }

    private function subscriberThatThrows(\Throwable $throwable): DomainEventSubscriberInterface
    {
        return new ThrowingDomainEventSubscriber($throwable);
    }

    private function envelopeFrom(DomainEvent $event): DomainEventEnvelope
    {
        return new DomainEventEnvelope(
            $event->eventId(),
            $event->eventName(),
            $event->occurredOn(),
            $event->toPrimitives()
        );
    }
}
