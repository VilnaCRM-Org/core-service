<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Async;

use App\Shared\Application\Bus\Event\IdempotentExecutorInterface;
use App\Shared\Application\Exception\DomainEventSubscribersFailedException;
use App\Shared\Application\Exception\MessageInProgressException;
use App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface;
use App\Shared\Application\Observability\Factory\EventSubscriberFailureMetricFactoryInterface;
use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Domain\Bus\Event\DomainEventSubscriberInterface;
use App\Shared\Infrastructure\Resolver\PermanentFailureResolver;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Handles domain events from the broker.
 *
 * Every subscriber runs, also after another one failed. Then one exception reports the failures, and
 * Messenger delivers the event again. The subscribers that already succeeded are skipped there.
 */
final readonly class DomainEventMessageHandler
{
    /**
     * @param iterable<DomainEventSubscriberInterface> $subscribers
     */
    public function __construct(
        private iterable $subscribers,
        private LoggerInterface $logger,
        private BusinessMetricsEmitterInterface $metricsEmitter,
        private EventSubscriberFailureMetricFactoryInterface $metricFactory,
        private DomainEventFactory $eventFactory,
        private IdempotentExecutorInterface $idempotentExecutor,
        private PermanentFailureResolver $permanentFailureResolver
    ) {
    }

    /**
     * @throws DomainEventSubscribersFailedException
     */
    public function __invoke(DomainEventEnvelope $envelope): void
    {
        $event = $this->eventFactory->fromEnvelope($envelope);

        $this->logger->debug('Processing domain event from queue', [
            'event_id' => $event->eventId(),
            'event_type' => $event::class,
            'event_name' => $event->eventName(),
        ]);

        $failures = [];
        foreach ($this->subscribers as $subscriber) {
            $failure = $this->subscriberHandlesEvent($subscriber, $event)
                ? $this->executeSubscriber($subscriber, $event)
                : null;
            if ($failure instanceof Throwable) {
                $failures[$subscriber::class] = $failure;
            }
        }

        $this->reportFailures($failures);
    }

    private function subscriberHandlesEvent(
        DomainEventSubscriberInterface $subscriber,
        DomainEvent $event
    ): bool {
        return in_array($event::class, $subscriber->subscribedTo(), true);
    }

    private function executeSubscriber(
        DomainEventSubscriberInterface $subscriber,
        DomainEvent $event
    ): ?Throwable {
        try {
            $this->idempotentExecutor->execute(
                $event->eventId(),
                $subscriber::class,
                static fn () => $subscriber($event)
            );
        } catch (MessageInProgressException $exception) {
            return $exception;
        } catch (Throwable $exception) {
            $this->handleSubscriberFailure($subscriber, $event, $exception);

            return $exception;
        }

        $this->logger->debug('Subscriber executed successfully', [
            'subscriber' => $subscriber::class,
            'event_id' => $event->eventId(),
        ]);

        return null;
    }

    /**
     * @param array<class-string, Throwable> $failures
     */
    private function reportFailures(array $failures): void
    {
        if ($failures === []) {
            return;
        }

        $transient = array_filter($failures, $this->isTransient(...));

        throw new DomainEventSubscribersFailedException(
            implode(', ', array_keys($failures)),
            $transient === [],
            current([...$transient, ...$failures])
        );
    }

    private function isTransient(Throwable $failure): bool
    {
        return $this->permanentFailureResolver->resolve($failure) === null;
    }

    private function handleSubscriberFailure(
        DomainEventSubscriberInterface $subscriber,
        DomainEvent $event,
        Throwable $exception
    ): void {
        // Note: Do NOT log payload - it may contain PII (GDPR/SOC2 compliance)
        $this->logger->error('Domain event subscriber execution failed in worker', [
            'error_code' => 'event_subscriber_failed',
            'subscriber' => $subscriber::class,
            'event_id' => $event->eventId(),
            'event_type' => $event::class,
            'event_name' => $event->eventName(),
            'exception' => $exception,
        ]);

        try {
            $metric = $this->metricFactory->create($subscriber::class, $event::class);
            $this->metricsEmitter->emit($metric);
        } catch (Throwable $metricException) {
            $this->logger->warning('Failed to emit subscriber failure metric', [
                'error_code' => 'metric_failed',
                'exception' => $metricException,
            ]);
        }
    }
}
