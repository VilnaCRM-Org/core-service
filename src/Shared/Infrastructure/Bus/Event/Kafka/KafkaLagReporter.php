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
            $lag = $this->lag($details['partitions']);
            if ($lag !== null) {
                $this->metricsEmitter->emit(new ConsumerLagMetric($topic, $lag));
            }
        }
    }

    /**
     * @param array<array{desired: bool, consumer_lag: int}> $partitions
     */
    private function lag(array $partitions): ?int
    {
        // The client keeps the last lag of a partition that moved to another consumer.
        $owned = array_filter(
            $partitions,
            static fn (array $partition): bool => $partition['desired']
        );
        if ($owned === []) {
            return 0;
        }

        $known = array_filter(
            array_column($owned, 'consumer_lag'),
            // -1: nothing is known yet.
            static fn (int $lag): bool => $lag >= 0
        );

        return $known === [] ? null : array_sum($known);
    }
}
