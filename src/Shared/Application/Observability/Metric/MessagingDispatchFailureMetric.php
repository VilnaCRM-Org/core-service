<?php

declare(strict_types=1);

namespace App\Shared\Application\Observability\Metric;

use App\Shared\Application\Observability\Metric\ValueObject\DispatchFailureMetricDimensions;
use App\Shared\Application\Observability\Metric\ValueObject\MetricDimensionsInterface;
use App\Shared\Application\Observability\Metric\ValueObject\MetricUnit;

/**
 * Metric emitted when dispatching domain event to the message broker fails.
 *
 * An alert rule of the chart watches it.
 * Uses pure Value Objects without service dependencies (DDD compliant).
 */
final readonly class MessagingDispatchFailureMetric extends BusinessMetric
{
    public function __construct(
        private string $eventType,
        float|int $value = 1
    ) {
        parent::__construct($value, new MetricUnit(MetricUnit::COUNT));
    }

    public function name(): string
    {
        return 'MessagingDispatchFailures';
    }

    public function dimensions(): MetricDimensionsInterface
    {
        return new DispatchFailureMetricDimensions(
            eventType: $this->eventType
        );
    }
}
