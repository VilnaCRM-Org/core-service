<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka\Factory;

use RdKafka\KafkaConsumer;
use RdKafka\Producer;

interface KafkaClientFactoryInterface
{
    public const DELIVERY_TIMEOUT_MS = 2000;

    /**
     * @param callable(Producer, \RdKafka\Message): void $onDelivery
     */
    public function createProducer(callable $onDelivery): Producer;

    /**
     * @param callable(KafkaConsumer, int, array<int, \RdKafka\TopicPartition>|null): void $onRebalance
     * @param callable(KafkaConsumer, string): void $onStatistics
     */
    public function createConsumer(
        string $topic,
        callable $onRebalance,
        callable $onStatistics
    ): KafkaConsumer;
}
