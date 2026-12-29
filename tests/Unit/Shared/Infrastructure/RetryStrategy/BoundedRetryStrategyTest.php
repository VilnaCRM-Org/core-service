<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\RetryStrategy;

use App\Shared\Application\Exception\DomainEventSubscribersFailedException;
use App\Shared\Application\Observability\Factory\RetryStrategyMetricFactory;
use App\Shared\Application\Observability\Metric\DlqRoutingMetric;
use App\Shared\Application\Observability\Metric\RetryAttemptMetric;
use App\Shared\Infrastructure\Resolver\PermanentFailureResolver;
use App\Shared\Infrastructure\RetryStrategy\BoundedRetryStrategy;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use DomainException;
use InvalidArgumentException;
use JsonException;
use LogicException;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Exception\ValidationFailedException as MessengerValidationFailedException;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Serializer\Exception\NotEncodableValueException;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException as ValidatorValidationFailedException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Throwable;
use TypeError;
use ValueError;

final class BoundedRetryStrategyTest extends UnitTestCase
{
    private BoundedRetryStrategy $retryStrategy;
    private BusinessMetricsEmitterSpy $metricsEmitter;
    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->metricsEmitter = new BusinessMetricsEmitterSpy();
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->retryStrategy = new BoundedRetryStrategy(
            5,
            1000,
            5,
            300000,
            new PermanentFailureResolver(),
            $this->metricsEmitter,
            new RetryStrategyMetricFactory(),
            $this->logger
        );
    }

    public function testIsRetryableReturnsTrueForUnknownException(): void
    {
        $this->assertTrue($this->retryStrategy->isRetryable(
            $this->envelope(),
            new RuntimeException('backend unavailable')
        ));

        $this->assertEmittedMetric(
            RetryAttemptMetric::class,
            'RetryAttempts',
            'retry',
            RuntimeException::class
        );
    }

    public function testIsRetryableReturnsTrueForTransientTransportException(): void
    {
        $exception = new class('Broker timeout') extends RuntimeException implements TransportExceptionInterface {
        };

        $this->assertTrue($this->retryStrategy->isRetryable(
            $this->envelope(),
            $exception
        ));

        $this->assertEmittedMetric(
            RetryAttemptMetric::class,
            'RetryAttempts',
            'retry',
            $exception::class
        );
    }

    public function testRetryMetricReportsRootCauseForWrappedRetryableException(): void
    {
        $rootCause = new \Exception('connection reset');
        $throwable = new RuntimeException('handler failed', 0, $rootCause);

        $this->assertTrue($this->retryStrategy->isRetryable(
            $this->envelope(),
            $throwable
        ));

        $this->assertEmittedMetric(
            RetryAttemptMetric::class,
            'RetryAttempts',
            'retry',
            \Exception::class
        );
    }

    public function testIsRetryableReturnsTrueWithoutThrowable(): void
    {
        $this->assertTrue($this->retryStrategy->isRetryable($this->envelope()));

        $this->assertEmittedMetric(
            RetryAttemptMetric::class,
            'RetryAttempts',
            'retry',
            'None'
        );
    }

    public function testIsRetryableReturnsFalseForPermanentFailure(): void
    {
        foreach ($this->permanentFailureCases() as $throwable) {
            $this->metricsEmitter->clear();

            $this->assertFalse($this->retryStrategy->isRetryable(
                $this->envelope(),
                $throwable
            ));

            $this->assertEmittedMetric(
                DlqRoutingMetric::class,
                'DlqRouted',
                'dlq',
                $throwable::class
            );
        }
    }

    public function testIsRetryableReturnsFalseForMessengerValidationFailure(): void
    {
        $violations = $this->createMock(ConstraintViolationListInterface::class);
        $throwable = new MessengerValidationFailedException(
            new \stdClass(),
            $violations,
            $this->envelope()
        );

        $this->assertFalse($this->retryStrategy->isRetryable(
            $this->envelope(),
            $throwable
        ));

        $this->assertEmittedMetric(
            DlqRoutingMetric::class,
            'DlqRouted',
            'dlq',
            MessengerValidationFailedException::class
        );
    }

    public function testIsRetryableReturnsFalseForValidatorFailure(): void
    {
        $violations = $this->createMock(ConstraintViolationListInterface::class);
        $violations->method('__toString')->willReturn('Invalid message');
        $throwable = new ValidatorValidationFailedException(
            new \stdClass(),
            $violations
        );

        $this->assertFalse($this->retryStrategy->isRetryable(
            $this->envelope(),
            $throwable
        ));

        $this->assertEmittedMetric(
            DlqRoutingMetric::class,
            'DlqRouted',
            'dlq',
            ValidatorValidationFailedException::class
        );
    }

    public function testIsRetryableInspectsWrappedPermanentFailure(): void
    {
        $wrapped = new TypeError('Invalid event payload');
        $throwable = new HandlerFailedException($this->envelope(), [$wrapped]);

        $this->assertFalse($this->retryStrategy->isRetryable(
            $this->envelope(),
            $throwable
        ));

        $this->assertEmittedMetric(
            DlqRoutingMetric::class,
            'DlqRouted',
            'dlq',
            TypeError::class
        );
    }

    public function testDlqMetricReportsMatchedPermanentFailure(): void
    {
        $rootCause = new RuntimeException('database unavailable');
        $permanentFailure = new DomainException('Domain rule failed', 0, $rootCause);
        $throwable = new RuntimeException('handler failed', 0, $permanentFailure);

        $this->assertFalse($this->retryStrategy->isRetryable(
            $this->envelope(),
            $throwable
        ));

        $this->assertEmittedMetric(
            DlqRoutingMetric::class,
            'DlqRouted',
            'dlq',
            DomainException::class
        );
    }

    public function testMetricsFailureDoesNotChangeRetryDecision(): void
    {
        $this->logger->expects(self::exactly(2))->method('warning')
            ->with('Failed to emit a retry metric', self::logicalAnd(
                self::arrayHasKey('exception'),
                self::callback(static fn (array $context): bool => $context['error_code'] === 'metric_failed')
            ));
        $this->metricsEmitter->failOnNextCall();

        $this->assertTrue($this->retryStrategy->isRetryable(
            $this->envelope(),
            new RuntimeException('backend unavailable')
        ));
        $this->assertSame(0, $this->metricsEmitter->count());

        $this->metricsEmitter->failOnNextCall();

        $this->assertFalse($this->retryStrategy->isRetryable(
            $this->envelope(),
            new TypeError('Invalid payload')
        ));

        $this->assertSame(0, $this->metricsEmitter->count());
    }

    public function testWaitingTimeGrowsUpToItsLimit(): void
    {
        foreach ([1000, 5000, 25000, 125000, 300000, 300000] as $retries => $expected) {
            self::assertSame(
                $expected,
                $this->retryStrategy->getWaitingTime($this->envelopeAfter($retries))
            );
        }
    }

    public function testAWrongCountWaitsLikeTheFirstRetry(): void
    {
        self::assertSame(1000, $this->retryStrategy->getWaitingTime($this->envelopeAfter(-1)));
    }

    public function testLastAttemptIsTheFifthRetry(): void
    {
        $failure = new RuntimeException('backend unavailable');

        self::assertTrue($this->retryStrategy->isRetryable($this->envelopeAfter(4), $failure));
        $this->metricsEmitter->clear();

        self::assertFalse($this->retryStrategy->isRetryable($this->envelopeAfter(5), $failure));
        $this->assertEmittedMetric(
            DlqRoutingMetric::class,
            'DlqRouted',
            'dlq',
            RuntimeException::class
        );
    }

    public function testSubscriberFailureIsRetriedUnlessItIsPermanent(): void
    {
        $cause = new DomainException('Domain rule failed');

        self::assertTrue($this->retryStrategy->isRetryable(
            $this->envelope(),
            new DomainEventSubscribersFailedException('A, B', false, $cause)
        ));
        self::assertFalse($this->retryStrategy->isRetryable(
            $this->envelope(),
            new DomainEventSubscribersFailedException('A, B', true, $cause)
        ));
    }

    /**
     * @return iterable<string, Throwable>
     */
    private function permanentFailureCases(): iterable
    {
        yield 'domain exception' => new DomainException('Domain rule failed');
        yield 'invalid argument' => new InvalidArgumentException('Invalid input');
        yield 'json exception' => new JsonException('Invalid JSON');
        yield 'logic exception' => new LogicException('Programmer error');
        yield 'message decoding' => new MessageDecodingFailedException('Bad envelope');
        yield 'serializer exception' => new NotEncodableValueException('Bad schema');
        yield 'type error' => new TypeError('Wrong type');
        yield 'value error' => new ValueError('Wrong value');
    }

    private function envelopeAfter(int $retries): Envelope
    {
        return $this->envelope()->with(new RedeliveryStamp($retries));
    }

    private function envelope(): Envelope
    {
        return new Envelope(new \stdClass());
    }

    /**
     * @param class-string $metricClass
     */
    private function assertEmittedMetric(
        string $metricClass,
        string $metricName,
        string $operation,
        string $exceptionType
    ): void {
        self::assertSame(1, $this->metricsEmitter->count());

        $metric = $this->metricsEmitter->emitted()->all()[0];
        self::assertInstanceOf($metricClass, $metric);
        self::assertSame($metricName, $metric->name());
        self::assertSame(1, $metric->value());
        self::assertSame('Messenger', $metric->dimensions()->values()->get('Endpoint'));
        self::assertSame($operation, $metric->dimensions()->values()->get('Operation'));
        self::assertSame('stdClass', $metric->dimensions()->values()->get('MessageType'));
        self::assertSame(
            $this->shortClassName($exceptionType),
            $metric->dimensions()->values()->get('ExceptionType')
        );
    }

    private function shortClassName(string $className): string
    {
        $parts = explode('\\', $className);

        return end($parts);
    }
}
