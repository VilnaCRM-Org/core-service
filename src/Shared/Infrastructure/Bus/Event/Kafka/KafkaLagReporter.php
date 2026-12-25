<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface;
use App\Shared\Application\Observability\Metric\ConsumerLagMetric;
use RdKafka\KafkaConsumer;

/**
 * Turns the statistics of the Kafka client into the number of messages that wait in each topic.
 */
final readonly class KafkaLagReporter
{
    public function __construct(private BusinessMetricsEmitterInterface $metricsEmitter)
    {
    }

    public function report(KafkaConsumer $_consumer, string $statistics): void
    {
        $topics = json_decode($statistics, true, flags: JSON_THROW_ON_ERROR)['topics'] ?? [];
        foreach ($topics as $topic => $details) {
            $lags = array_filter(
                array_column($details['partitions'], 'consumer_lag'),
                // -1: another consumer has the partition, or nothing is known yet.
                static fn (int $lag): bool => $lag >= 0
            );
            if ($lags !== []) {
                $this->metricsEmitter->emit(new ConsumerLagMetric($topic, array_sum($lags)));
            }
        }
    }
}
