<?php

declare(strict_types=1);

namespace App\Shared\Application\Observability\Metric;

use App\Shared\Application\Observability\Metric\ValueObject\MetricUnit;

/**
 * The customers whose cache entries the sweep removed.
 */
final readonly class CacheReconcileInvalidationsMetric extends EndpointOperationBusinessMetric
{
    public function __construct(int $customers)
    {
        parent::__construct($customers, new MetricUnit(MetricUnit::COUNT));
    }

    public function name(): string
    {
        return 'CacheReconcileInvalidations';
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
