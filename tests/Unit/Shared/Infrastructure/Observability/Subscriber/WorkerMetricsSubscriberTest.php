<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Subscriber;

use App\Shared\Infrastructure\Observability\Collection\PrometheusSampleCollection;
use App\Shared\Infrastructure\Observability\Formatter\PrometheusTextFormatter;
use App\Shared\Infrastructure\Observability\Storage\PrometheusStorageInterface;
use App\Shared\Infrastructure\Observability\Subscriber\WorkerMetricsSubscriber;
use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;
use App\Tests\Unit\UnitTestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

final class WorkerMetricsSubscriberTest extends UnitTestCase
{
    public function testWritesTheMetricsOnceASecond(): void
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects(self::exactly(2))->method('dumpFile')
            ->with('/run/metrics', "# TYPE lag gauge\nlag 3\n");
        $clock = new MockClock('2026-12-25 12:00:00');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $subscriber = $this->subscriber('/run/metrics', $filesystem, $clock, $logger);

        $subscriber->onWorkerRunning();
        $subscriber->onWorkerRunning();
        $clock->sleep(1);
        $subscriber->onWorkerRunning();
    }

    public function testWritesNothingWithoutAFile(): void
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects(self::never())->method('dumpFile');

        $this->subscriber(
            '',
            $filesystem,
            new MockClock(),
            $this->createMock(LoggerInterface::class)
        )->onWorkerRunning();
    }

    public function testAFullDiskDoesNotStopTheWorker(): void
    {
        $failure = new IOException('disk full');
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('dumpFile')->willThrowException($failure);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(
            'Failed to write the metrics of the worker',
            ['error_code' => 'metric_failed', 'exception' => $failure]
        );

        $this->subscriber('/run/metrics', $filesystem, new MockClock(), $logger)
            ->onWorkerRunning();
    }

    private function subscriber(
        string $file,
        Filesystem $filesystem,
        MockClock $clock,
        LoggerInterface $logger
    ): WorkerMetricsSubscriber {
        $storage = $this->createMock(PrometheusStorageInterface::class);
        $storage->method('samples')->willReturn(new PrometheusSampleCollection(
            new PrometheusSample('lag', PrometheusSample::GAUGE, [], 3)
        ));

        return new WorkerMetricsSubscriber(
            $file,
            $storage,
            new PrometheusTextFormatter(),
            $filesystem,
            $clock,
            $logger
        );
    }
}
