<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Emitter;

use App\Core\Customer\Application\Metric\CustomersCreatedMetric;
use App\Core\Customer\Application\Metric\CustomersDeletedMetric;
use App\Shared\Application\Observability\Metric\Collection\MetricCollection;
use App\Shared\Infrastructure\Observability\Emitter\PrometheusBusinessMetricsEmitter;
use App\Shared\Infrastructure\Observability\Factory\PrometheusSampleFactory;
use App\Shared\Infrastructure\Observability\Storage\PrometheusStorageInterface;
use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;
use App\Tests\Unit\UnitTestCase;
use Psr\Log\LoggerInterface;

final class PrometheusBusinessMetricsEmitterTest extends UnitTestCase
{
    public function testRecordsEveryMetricOfACollection(): void
    {
        $recorded = [];
        $storage = $this->createMock(PrometheusStorageInterface::class);
        $storage->method('record')->willReturnCallback(
            static function (PrometheusSample $sample) use (&$recorded): void {
                $recorded[] = $sample->name();
            }
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('error');

        (new PrometheusBusinessMetricsEmitter(new PrometheusSampleFactory(), $storage, $logger))
            ->emitCollection(new MetricCollection(
                new CustomersCreatedMetric(),
                new CustomersDeletedMetric()
            ));

        self::assertSame(['customers_created_total', 'customers_deleted_total'], $recorded);
    }

    public function testAFailingStorageIsLoggedAndDoesNotBreakTheRequest(): void
    {
        $storage = $this->createMock(PrometheusStorageInterface::class);
        $storage->method('record')->willThrowException(new \RuntimeException('no memory'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with('Failed to record a metric', [
            'metric' => 'CustomersCreated',
            'error' => 'no memory',
            'exception_class' => \RuntimeException::class,
        ]);

        (new PrometheusBusinessMetricsEmitter(new PrometheusSampleFactory(), $storage, $logger))
            ->emit(new CustomersCreatedMetric());
    }
}
