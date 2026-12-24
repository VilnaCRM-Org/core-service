<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\Observability\Metric;

use App\Shared\Application\Observability\Metric\BusinessMetric;
use App\Shared\Application\Observability\Metric\ValueObject\MetricDimensionsInterface;
use App\Shared\Application\Observability\Metric\ValueObject\MetricUnit;

/**
 * Test metric with a free unit and a dimension that is not an allowed label.
 */
final readonly class TestPathMetric extends BusinessMetric
{
    public function __construct(string $unit)
    {
        parent::__construct(1, new MetricUnit($unit));
    }

    public function name(): string
    {
        return 'Custom';
    }

    public function dimensions(): MetricDimensionsInterface
    {
        return new TestPathDimensions();
    }
}
