<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Emitter;

use App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface;
use App\Shared\Application\Observability\Metric\BusinessMetric;
use App\Shared\Application\Observability\Metric\Collection\MetricCollection;
use App\Shared\Infrastructure\Observability\Factory\PrometheusSampleFactory;
use App\Shared\Infrastructure\Observability\Storage\PrometheusStorageInterface;
use Psr\Log\LoggerInterface;

/**
 * Counts business metrics for the next scrape. A metric that cannot be recorded is logged and
 * never breaks the request it belongs to.
 */
final readonly class PrometheusBusinessMetricsEmitter implements BusinessMetricsEmitterInterface
{
    public function __construct(
        private PrometheusSampleFactory $sampleFactory,
        private PrometheusStorageInterface $storage,
        private LoggerInterface $logger
    ) {
    }

    public function emit(BusinessMetric $metric): void
    {
        try {
            $this->storage->record($this->sampleFactory->create($metric));
        } catch (\Throwable $exception) {
            $this->logger->error('Failed to record a metric', [
                'metric' => $metric->name(),
                'error' => $exception->getMessage(),
                'exception_class' => $exception::class,
            ]);
        }
    }

    public function emitCollection(MetricCollection $metrics): void
    {
        foreach ($metrics as $metric) {
            $this->emit($metric);
        }
    }
}
