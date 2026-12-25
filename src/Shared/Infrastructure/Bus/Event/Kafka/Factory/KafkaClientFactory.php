<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka\Factory;

use RdKafka\KafkaConsumer;
use RdKafka\Producer;

final readonly class KafkaClientFactory implements KafkaClientFactoryInterface
{
    public function __construct(private KafkaConfigurationFactory $configurationFactory)
    {
    }

    /**
     * @param callable(Producer, \RdKafka\Message): void $onDelivery
     */
    public function createProducer(callable $onDelivery): Producer
    {
        return new Producer($this->configurationFactory->createForProducer($onDelivery));
    }

    /**
     * @param callable(KafkaConsumer, int, array<int, \RdKafka\TopicPartition>|null): void $onRebalance
     * @param callable(KafkaConsumer, string): void $onStatistics
     */
    public function createConsumer(
        string $topic,
        callable $onRebalance,
        callable $onStatistics
    ): KafkaConsumer {
        return new KafkaConsumer(
            $this->configurationFactory->createForConsumer($topic, $onRebalance, $onStatistics)
        );
    }
}
