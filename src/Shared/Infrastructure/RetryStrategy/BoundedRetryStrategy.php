<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\RetryStrategy;

use App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface;
use App\Shared\Application\Observability\Factory\RetryStrategyMetricFactory;
use App\Shared\Application\Observability\Metric\BusinessMetric;
use App\Shared\Infrastructure\Resolver\PermanentFailureResolver;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Throwable;

/**
 * Tries a message a fixed number of times with growing delays, then lets it go to the dead letters.
 */
final readonly class BoundedRetryStrategy implements RetryStrategyInterface
{
    public function __construct(
        private int $maxRetries,
        private int $delayMs,
        private int $multiplier,
        private int $maxDelayMs,
        private PermanentFailureResolver $permanentFailureResolver,
        private BusinessMetricsEmitterInterface $metricsEmitter,
        private RetryStrategyMetricFactory $metricFactory,
        private LoggerInterface $logger
    ) {
    }

    public function isRetryable(Envelope $message, ?Throwable $throwable = null): bool
    {
        $permanentFailure = $this->permanentFailureResolver->resolve($throwable);
        if ($permanentFailure instanceof Throwable || $this->isExhausted($message)) {
            $this->emitMetric($this->metricFactory->dlqRouting(
                $message->getMessage()::class,
                $this->exceptionType($permanentFailure ?? $this->rootCause($throwable))
            ));

            return false;
        }

        $this->emitMetric($this->metricFactory->retryAttempt(
            $message->getMessage()::class,
            $this->exceptionType($this->rootCause($throwable))
        ));

        return true;
    }

    public function getWaitingTime(Envelope $message, ?Throwable $throwable = null): int
    {
        // A negative count makes the power a fraction, and the error would stop the worker.
        $retries = max(0, RedeliveryStamp::getRetryCountFromEnvelope($message));

        return min($this->maxDelayMs, $this->delayMs * $this->multiplier ** $retries);
    }

    private function isExhausted(Envelope $message): bool
    {
        return RedeliveryStamp::getRetryCountFromEnvelope($message) >= $this->maxRetries;
    }

    private function emitMetric(BusinessMetric $metric): void
    {
        try {
            $this->metricsEmitter->emit($metric);
        } catch (Throwable $exception) {
            // Retry decisions must not depend on observability availability.
            $this->logger->warning('Failed to emit a retry metric', [
                'error_code' => 'metric_failed',
                'exception' => $exception,
            ]);
        }
    }

    private function exceptionType(?Throwable $throwable): string
    {
        return $throwable instanceof Throwable ? $throwable::class : 'None';
    }

    private function rootCause(?Throwable $throwable): ?Throwable
    {
        while ($throwable?->getPrevious() instanceof Throwable) {
            $throwable = $throwable->getPrevious();
        }

        return $throwable;
    }
}
