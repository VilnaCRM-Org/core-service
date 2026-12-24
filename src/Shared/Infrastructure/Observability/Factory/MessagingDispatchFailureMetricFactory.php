<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Factory;

use App\Shared\Application\Observability\Factory\MessagingDispatchFailureMetricFactoryInterface;
use App\Shared\Application\Observability\Metric\MessagingDispatchFailureMetric;

/**
 * Factory for creating message dispatch failure metrics.
 *
 * Creates metrics with pure Value Objects - no service dependencies passed.
 */
final readonly class MessagingDispatchFailureMetricFactory implements
    MessagingDispatchFailureMetricFactoryInterface
{
    public function create(string $eventType): MessagingDispatchFailureMetric
    {
        return new MessagingDispatchFailureMetric(eventType: $eventType);
    }
}
