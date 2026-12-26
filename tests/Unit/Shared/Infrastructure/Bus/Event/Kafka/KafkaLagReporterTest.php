<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaLagReporter;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use RdKafka\KafkaConsumer;

final class KafkaLagReporterTest extends UnitTestCase
{
    public function testReportsTheKnownLagsOfThePartitionsThatTheWorkerHas(): void
    {
        $metrics = new BusinessMetricsEmitterSpy();
        $partition = static fn (bool $owned, int $lag, int $committed, int $lowest): array => [
            'desired' => $owned,
            'consumer_lag' => $lag,
            'committed_offset' => $committed,
            'lo_offset' => $lowest,
            'hi_offset' => $lowest < 0 ? -1001 : 100,
        ];
        $owned = static fn (int $lag): array => $partition(true, $lag, 0, 0);
        $lost = static fn (int $lag): array => $partition(false, $lag, 0, 0);
        $statistics = json_encode(['topics' => [
            'events' => ['partitions' => [
                '0' => $owned(3),
                '1' => $owned(-1),
                '2' => $owned(4),
                '3' => $lost(1408),
                '-1' => $lost(-1),
            ],
            ],
            'unknown' => ['partitions' => ['0' => $owned(-1), '1' => $lost(5)]],
            'never committed' => ['partitions' => [
                '0' => $partition(true, -1, -1001, 0),
                '1' => $partition(true, -1, -1001, 40),
                '2' => $partition(true, -1, -1001, -1001),
            ],
            ],
            'empty' => ['partitions' => ['0' => $owned(0)]],
            'moved' => ['partitions' => ['0' => $lost(934), '-1' => $lost(-1)]],
        ],
        ], JSON_THROW_ON_ERROR);

        (new KafkaLagReporter($metrics))->report(
            $this->createMock(KafkaConsumer::class),
            $statistics
        );

        $reported = [];
        foreach ($metrics->emitted()->all() as $metric) {
            self::assertSame('MessagingConsumerLag', $metric->name());
            $reported[$metric->dimensions()->values()->get('Topic')] = $metric->value();
        }
        self::assertSame([
            'events' => 7,
            'never committed' => 160,
            'empty' => 0,
            'moved' => 0,
        ], $reported);
    }

    public function testReportsNothingBeforeTheFirstTopic(): void
    {
        $metrics = new BusinessMetricsEmitterSpy();

        (new KafkaLagReporter($metrics))->report($this->createMock(KafkaConsumer::class), '{}');

        self::assertSame(0, $metrics->count());
    }
}
