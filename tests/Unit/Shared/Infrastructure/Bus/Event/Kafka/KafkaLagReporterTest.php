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
        $owned = static fn (int $lag): array => ['desired' => true, 'consumer_lag' => $lag];
        $lost = static fn (int $lag): array => ['desired' => false, 'consumer_lag' => $lag];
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
        self::assertSame(['events' => 7, 'empty' => 0, 'moved' => 0], $reported);
    }

    public function testReportsNothingBeforeTheFirstTopic(): void
    {
        $metrics = new BusinessMetricsEmitterSpy();

        (new KafkaLagReporter($metrics))->report($this->createMock(KafkaConsumer::class), '{}');

        self::assertSame(0, $metrics->count());
    }
}
