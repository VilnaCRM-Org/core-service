<?php

declare(strict_types=1);

namespace App\Shared\Application\Observability\Metric;

use App\Shared\Application\Observability\Metric\ValueObject\MetricUnit;

/**
 * One finished run of the cache sweep.
 */
final readonly class CacheReconcileRunsMetric extends EndpointOperationBusinessMetric
{
    public function __construct()
    {
        parent::__construct(1, new MetricUnit(MetricUnit::COUNT));
    }

    public function name(): string
    {
        return 'CacheReconcileRuns';
    }

    protected function endpoint(): string
    {
        return 'Cache';
    }

    protected function operation(): string
    {
        return 'reconcile';
    }
}
