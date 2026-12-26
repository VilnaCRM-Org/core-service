<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Factory;

use App\Shared\Application\Observability\Metric\BusinessMetric;
use App\Shared\Application\Observability\Metric\ValueObject\MetricUnit;
use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;
use InvalidArgumentException;

/**
 * Translates a business metric into a Prometheus series.
 *
 * `CustomersCreated` with the unit Count becomes the counter `customers_created_total`; the unit
 * None marks a gauge, whose name gets no suffix. Only the labels listed here exist: each has a
 * small, fixed set of values. A new label is a decision about the memory of the metrics store.
 */
final readonly class PrometheusSampleFactory
{
    private const LABELS = [
        'Context' => 'context',
        'Endpoint' => 'endpoint',
        'EventType' => 'event_type',
        'ExceptionType' => 'exception_type',
        'Family' => 'cache_family',
        'MessageType' => 'message_type',
        'Operation' => 'operation',
        'Result' => 'result',
        'Source' => 'source',
        'Subscriber' => 'subscriber',
        'Topic' => 'topic',
    ];

    public function create(BusinessMetric $metric): PrometheusSample
    {
        $name = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $metric->name()));

        return match ($metric->unit()->value()) {
            MetricUnit::COUNT => new PrometheusSample(
                $name . '_total',
                PrometheusSample::COUNTER,
                $this->labels($metric),
                $metric->value()
            ),
            MetricUnit::NONE => new PrometheusSample(
                $name,
                PrometheusSample::GAUGE,
                $this->labels($metric),
                $metric->value()
            ),
            default => throw new InvalidArgumentException(sprintf(
                'The unit %s of the metric %s has no Prometheus type.',
                $metric->unit()->value(),
                $metric->name()
            )),
        };
    }

    /**
     * @return array<string, string>
     */
    private function labels(BusinessMetric $metric): array
    {
        $labels = [];
        foreach ($metric->dimensions()->values() as $dimension) {
            $label = self::LABELS[$dimension->key()] ?? null;
            if ($label === null) {
                throw new InvalidArgumentException(sprintf(
                    'The dimension %s of the metric %s is not an allowed label.',
                    $dimension->key(),
                    $metric->name()
                ));
            }

            $labels[$label] = $dimension->value();
        }

        return $labels;
    }
}
