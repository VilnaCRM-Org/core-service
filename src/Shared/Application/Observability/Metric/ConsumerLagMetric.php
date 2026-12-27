<?php

declare(strict_types=1);

namespace App\Shared\Application\Observability\Metric;

use App\Shared\Application\Observability\Metric\ValueObject\MetricUnit;
use App\Shared\Application\Observability\Metric\ValueObject\TopicMetricDimensions;

/**
 * The number of messages of a topic that this consumer has not handled yet.
 */
final readonly class ConsumerLagMetric extends BusinessMetric
{
    public function __construct(private string $topic, int $lag)
    {
        parent::__construct($lag, new MetricUnit(MetricUnit::NONE));
    }

    public function name(): string
    {
        return 'MessagingConsumerLag';
    }

    public function dimensions(): TopicMetricDimensions
    {
        return new TopicMetricDimensions($this->topic);
    }
}
