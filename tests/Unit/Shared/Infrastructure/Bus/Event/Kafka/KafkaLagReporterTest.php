<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaLagReporter;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use RdKafka\KafkaConsumer;

final class KafkaLagReporterTest extends UnitTestCase
{
    public function testReportsTheSumOfTheKnownLagsOfEachTopic(): void
    {
        $metrics = new BusinessMetricsEmitterSpy();
        $statistics = json_encode(['topics' => [
            'events' => ['partitions' => [
                '0' => ['consumer_lag' => 3],
                '1' => ['consumer_lag' => 0],
                '2' => ['consumer_lag' => 4],
                '-1' => ['consumer_lag' => -1],
            ],
            ],
            'unknown' => ['partitions' => ['0' => ['consumer_lag' => -1]]],
            'empty' => ['partitions' => ['0' => ['consumer_lag' => 0]]],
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
        self::assertSame(['events' => 7, 'empty' => 0], $reported);
    }

    public function testReportsNothingBeforeTheFirstTopic(): void
    {
        $metrics = new BusinessMetricsEmitterSpy();

        (new KafkaLagReporter($metrics))->report($this->createMock(KafkaConsumer::class), '{}');

        self::assertSame(0, $metrics->count());
    }
}
