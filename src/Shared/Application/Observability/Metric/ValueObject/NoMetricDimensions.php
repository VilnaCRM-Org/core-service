<?php

declare(strict_types=1);

namespace App\Shared\Application\Observability\Metric\ValueObject;

use App\Shared\Application\Observability\Metric\Collection\MetricDimensions;

final readonly class NoMetricDimensions implements MetricDimensionsInterface
{
    public function values(): MetricDimensions
    {
        return new MetricDimensions();
    }
}
