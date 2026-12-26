<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaClientFactoryInterface;
use App\Shared\Infrastructure\Bus\Event\Kafka\Validator\KafkaMessageTypeValidator;
use RdKafka\KafkaConsumer;
use RdKafka\Message;
use RdKafka\TopicPartition;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Throwable;

/**
 * Reads one topic as a member of a consumer group.
 *
 * Kafka has no delayed messages. A message that is not due yet waits here, and its partition is
 * paused: nothing behind it is read, and the consumer still answers the broker. It is not committed,
 * so another consumer reads it again when this one stops.
 */
final class KafkaReceiver implements ReceiverInterface
{
    /**
     * The client fetches in the background, so a poll only takes what is already here. The worker
     * polls each topic before every message: a wait on an empty one would slow down all others.
     */
    private const POLL_TIMEOUT_MS = 0;

    /** The longest delay of a retry. A longer one is an error and must not block its partition. */
    private const MAX_DELAY_MS = 300000;

    /** What a poll returns while nothing is wrong with this consumer. */
    private const NOTHING_TO_READ = [
        RD_KAFKA_RESP_ERR__TIMED_OUT,
        RD_KAFKA_RESP_ERR__PARTITION_EOF,
        RD_KAFKA_RESP_ERR__TRANSPORT,
        RD_KAFKA_RESP_ERR__ALL_BROKERS_DOWN,
        RD_KAFKA_RESP_ERR__MAX_POLL_EXCEEDED,
    ];

    private ?KafkaConsumer $consumer = null;

    /** @var array<int, Envelope> by partition */
    private array $waiting = [];

    public function __construct(
        private readonly string $topic,
        private readonly KafkaClientFactoryInterface $clientFactory,
        private readonly SerializerInterface $serializer,
        private readonly KafkaMessageTypeValidator $typeValidator,
        private readonly UndecodableMessageHandler $undecodableMessageHandler,
        private readonly KafkaLagReporter $lagReporter,
        private readonly ClockInterface $clock
    ) {
    }

    /**
     * @return list<Envelope>
     */
    public function get(): iterable
    {
        foreach ($this->waiting as $partition => $envelope) {
            if ($this->isDue($envelope)) {
                unset($this->waiting[$partition]);
                $this->consumer()->resumePartitions([$this->partition($partition)]);

                return [$envelope];
            }
        }

        $message = $this->consumer()->consume(self::POLL_TIMEOUT_MS);
        if ($message->err !== RD_KAFKA_RESP_ERR_NO_ERROR) {
            return $this->nothing($message);
        }

        return $this->receive($message);
    }

    public function ack(Envelope $envelope): void
    {
        $this->consumer()->commit($envelope->last(KafkaMessageStamp::class)->getMessage());
    }

    /**
     * The worker has already sent the message to its next topic, so this topic is done with it.
     */
    public function reject(Envelope $envelope): void
    {
        $this->ack($envelope);
    }

    /**
     * @return list<Envelope>
     */
    private function nothing(Message $message): array
    {
        if (! in_array($message->err, self::NOTHING_TO_READ, true)) {
            throw new TransportException($message->errstr(), $message->err);
        }

        return [];
    }

    /**
     * @return list<Envelope>
     */
    private function receive(Message $message): array
    {
        try {
            $this->typeValidator->validate($message->headers ?? []);
            $envelope = $this->serializer->decode([
                'body' => $message->payload,
                'headers' => $message->headers,
            ])->with(new KafkaMessageStamp($message));
        } catch (Throwable $exception) {
            // Any failure, not only that of the decoder: a wrong type fails elsewhere, and a message
            // that is not committed would stop the worker again after each restart.
            $this->undecodableMessageHandler->handle($message, $exception);
            $this->consumer()->commit($message);

            return [];
        }

        if ($this->isDue($envelope)) {
            return [$envelope];
        }

        $this->waiting[$message->partition] = $envelope;
        $this->consumer()->pausePartitions([$this->partition($message->partition)]);

        return [];
    }

    private function isDue(Envelope $envelope): bool
    {
        $delay = $envelope->last(DelayStamp::class);
        if (! $delay instanceof DelayStamp) {
            // Not a question of time, so a clock of the broker that is ahead changes nothing.
            return true;
        }

        $dueAt = $envelope->last(KafkaMessageStamp::class)->getMessage()->timestamp
            + min($delay->getDelay(), self::MAX_DELAY_MS);

        return $dueAt <= $this->clock->now()->format('Uv');
    }

    private function consumer(): KafkaConsumer
    {
        if ($this->consumer === null) {
            $this->consumer = $this->clientFactory->createConsumer(
                $this->topic,
                $this->onRebalance(...),
                $this->lagReporter->report(...)
            );
            $this->consumer->subscribe([$this->topic]);
        }

        return $this->consumer;
    }

    /**
     * @param array<int, TopicPartition>|null $partitions
     */
    private function onRebalance(
        KafkaConsumer $consumer,
        int $error,
        ?array $partitions = null
    ): void {
        // Whoever owns the partitions next reads the waiting messages again.
        $this->waiting = [];

        if ($error !== RD_KAFKA_RESP_ERR__ASSIGN_PARTITIONS) {
            $consumer->assign(null);

            return;
        }

        $consumer->assign($partitions);
        $consumer->resumePartitions($partitions ?? []);
    }

    private function partition(int $partition): TopicPartition
    {
        return new TopicPartition($this->topic, $partition);
    }
}
