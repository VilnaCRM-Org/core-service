<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Infrastructure\Resolver\KafkaMessageKeyResolver;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * One Kafka topic as a transport of Messenger. It never creates a topic: the platform does.
 */
final readonly class KafkaTransport implements TransportInterface
{
    public function __construct(
        private string $topic,
        private KafkaPublisher $publisher,
        private ReceiverInterface $receiver,
        private SerializerInterface $serializer,
        private KafkaMessageKeyResolver $keyResolver
    ) {
    }

    public function send(Envelope $envelope): Envelope
    {
        $encoded = $this->serializer->encode($envelope);
        $this->publisher->publish(
            $this->topic,
            $this->keyResolver->resolve($envelope->getMessage()),
            $encoded['body'],
            $encoded['headers'] ?? []
        );

        return $envelope;
    }

    /**
     * @return iterable<Envelope>
     */
    public function get(): iterable
    {
        return $this->receiver->get();
    }

    public function ack(Envelope $envelope): void
    {
        $this->receiver->ack($envelope);
    }

    public function reject(Envelope $envelope): void
    {
        $this->receiver->reject($envelope);
    }
}
