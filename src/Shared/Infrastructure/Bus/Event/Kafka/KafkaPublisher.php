<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaClientFactoryInterface;
use RdKafka\Message;
use RdKafka\Producer;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Exception\TransportException;

/**
 * Sends one message and waits until all in-sync replicas have it.
 *
 * A request waits for this, so an outage must stay cheap: after a failure the next messages fail at
 * once for a while, and only then the broker is asked again.
 */
final class KafkaPublisher
{
    private const PAUSE_AFTER_FAILURE = '+10 seconds';

    private ?Producer $producer = null;
    private ?\DateTimeImmutable $pausedUntil = null;
    private string $error = '';

    public function __construct(
        private readonly KafkaClientFactoryInterface $clientFactory,
        private readonly ClockInterface $clock
    ) {
    }

    /**
     * @param array<string, string> $headers
     */
    public function publish(string $topic, ?string $key, string $body, array $headers): void
    {
        if ($this->pausedUntil !== null && $this->clock->now() < $this->pausedUntil) {
            throw new TransportException('Kafka failed a moment ago and is not asked again yet.');
        }

        $this->error = '';
        $this->producer ??= $this->clientFactory->createProducer($this->onDelivery(...));
        $this->producer->newTopic($topic)->producev(
            RD_KAFKA_PARTITION_UA,
            0,
            $body,
            $key,
            $headers
        );
        $this->waitForDelivery($this->producer);
    }

    private function waitForDelivery(Producer $producer): void
    {
        $result = $producer->flush(KafkaClientFactoryInterface::DELIVERY_TIMEOUT_MS * 2);
        if ($result === RD_KAFKA_RESP_ERR_NO_ERROR && $this->error === '') {
            return;
        }

        // A producer can be broken for good after an error, so the next message gets a new one.
        $producer->purge(RD_KAFKA_PURGE_F_QUEUE | RD_KAFKA_PURGE_F_INFLIGHT);
        $this->producer = null;
        $this->pausedUntil = $this->clock->now()->modify(self::PAUSE_AFTER_FAILURE);

        throw new TransportException(sprintf(
            'Kafka did not take the message: %s',
            $this->error === '' ? rd_kafka_err2str($result) : $this->error
        ));
    }

    private function onDelivery(Producer $_producer, Message $message): void
    {
        if ($message->err !== RD_KAFKA_RESP_ERR_NO_ERROR) {
            $this->error = rd_kafka_err2str($message->err);
        }
    }
}
