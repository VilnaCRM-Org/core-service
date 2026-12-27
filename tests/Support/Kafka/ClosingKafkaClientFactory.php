<?php

declare(strict_types=1);

namespace App\Tests\Support\Kafka;

use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaClientFactoryInterface;
use RdKafka\KafkaConsumer;
use RdKafka\Producer;

/**
 * Remembers its last consumer, so that a test can end it as the end of a worker does.
 */
final class ClosingKafkaClientFactory implements KafkaClientFactoryInterface
{
    private ?KafkaConsumer $consumer = null;

    public function __construct(private readonly KafkaClientFactoryInterface $inner)
    {
    }

    public function createProducer(callable $onDelivery): Producer
    {
        return $this->inner->createProducer($onDelivery);
    }

    public function createConsumer(
        string $topic,
        callable $onRebalance,
        callable $onStatistics
    ): KafkaConsumer {
        return $this->consumer = $this->inner
            ->createConsumer($topic, $onRebalance, $onStatistics);
    }

    public function closeConsumer(): void
    {
        $this->consumer?->close();
        $this->consumer = null;
    }
}
