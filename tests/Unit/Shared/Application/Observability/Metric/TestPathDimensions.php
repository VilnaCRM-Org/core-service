<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Observability\Metric;

use App\Shared\Application\Observability\Metric\Collection\MetricDimensions;
use App\Shared\Application\Observability\Metric\ValueObject\MetricDimension;
use App\Shared\Application\Observability\Metric\ValueObject\MetricDimensionsInterface;

final readonly class TestPathDimensions implements MetricDimensionsInterface
{
    public function values(): MetricDimensions
    {
        return new MetricDimensions(new MetricDimension('Path', '/api/secret'));
    }
}
