<?php

declare(strict_types=1);

namespace App\Tests\Unit\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Application\EventSub\BrokerCheckSubscriber;
use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use App\Shared\Application\Observability\Metric\MessagingBrokerUpMetric;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class BrokerCheckSubscriberTest extends UnitTestCase
{
    private BusinessMetricsEmitterSpy $metrics;

    protected function setUp(): void
    {
        parent::setUp();

        $this->metrics = new BusinessMetricsEmitterSpy();
    }

    public function testReachableBrokerIsReportedAsUp(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($server);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $this->check((string) stream_socket_get_name($server, false), $logger);
        fclose($server);

        self::assertEquals([new MessagingBrokerUpMetric(true)], $this->metrics->emittedRaw());
    }

    public function testUnreachableBrokerIsReportedAsDownAndNotFatal(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with(
                'Health check degraded: the message broker is unreachable',
                ['error_code' => 'broker_unreachable', 'detail' => 'Connection refused']
            );

        $handler = static fn (): bool => false;
        set_error_handler($handler);
        error_clear_last();
        $this->check('127.0.0.1:1', $logger);
        $handlerAfterwards = set_error_handler(null);
        restore_error_handler();
        restore_error_handler();

        self::assertNull(error_get_last());
        self::assertSame($handler, $handlerAfterwards);

        self::assertEquals([new MessagingBrokerUpMetric(false)], $this->metrics->emittedRaw());
    }

    public function testNothingIsCheckedWithoutABroker(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $this->check('', $logger);

        self::assertSame([], $this->metrics->emittedRaw());
    }

    public function testRegistersHealthCheckListenerAttribute(): void
    {
        $listener = (new ReflectionClass(BrokerCheckSubscriber::class))
            ->getAttributes(AsEventListener::class)[0]
            ->newInstance();

        self::assertSame(HealthCheckEvent::class, $listener->event);
        self::assertSame('onHealthCheck', $listener->method);
    }

    private function check(string $address, LoggerInterface $logger): void
    {
        (new BrokerCheckSubscriber($address, $this->metrics, $logger))
            ->onHealthCheck(new HealthCheckEvent());
    }
}
