<?php

declare(strict_types=1);

namespace App\Shared\Application\Observability\Metric;

use App\Shared\Application\Observability\Metric\ValueObject\MetricDimensionsInterface;
use App\Shared\Application\Observability\Metric\ValueObject\MetricUnit;
use App\Shared\Application\Observability\Metric\ValueObject\NoMetricDimensions;

/**
 * 1 when the last health check reached the message broker, else 0.
 */
final readonly class MessagingBrokerUpMetric extends BusinessMetric
{
    public function __construct(bool $isUp)
    {
        parent::__construct((int) $isUp, new MetricUnit(MetricUnit::NONE));
    }

    public function name(): string
    {
        return 'MessagingBrokerUp';
    }

    public function dimensions(): MetricDimensionsInterface
    {
        return new NoMetricDimensions();
    }
}
