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
     * @param array<array{
     *     desired: bool, consumer_lag: int, committed_offset: int, lo_offset: int, hi_offset: int
     * }> $partitions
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
            array_map($this->partitionLag(...), $owned),
            static fn (int $lag): bool => $lag >= 0
        );

        return $known === [] ? null : array_sum($known);
    }

    /**
     * @param array{
     *     consumer_lag: int, committed_offset: int, lo_offset: int, hi_offset: int
     * } $partition
     */
    private function partitionLag(array $partition): int
    {
        // Without a commit the client knows no lag, but every message still waits. A negative
        // offset is not known yet.
        return $partition['committed_offset'] < 0 && $partition['lo_offset'] >= 0
            ? $partition['hi_offset'] - $partition['lo_offset']
            : $partition['consumer_lag'];
    }
}
