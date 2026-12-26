<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaClientFactory;
use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaConfigurationFactory;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaPublisher;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RdKafka\KafkaConsumer;
use RdKafka\Message;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Uid\Uuid;

/**
 * Against the broker and the topics of the compose stack.
 */
final class KafkaTest extends TestCase
{
    private const TOPIC = 'core.cache-refresh.v1.retry';

    public function testANewConsumerGroupReadsWhatWasSentBeforeIt(): void
    {
        $body = (string) Uuid::v7();
        $clients = $this->clients('kafka:9092');
        (new KafkaPublisher($clients, new NativeClock()))
            ->publish(self::TOPIC, 'key', $body, ['type' => 'test']);

        $message = $this->read($clients, $body);

        self::assertSame('key', $message->key);
        self::assertSame(['type' => 'test'], $message->headers);
    }

    public function testRefusesATopicThatThePlatformDidNotCreate(): void
    {
        $this->expectException(TransportException::class);

        (new KafkaPublisher($this->clients('kafka:9092'), new NativeClock()))
            ->publish('core.unknown.v1', null, 'body', []);
    }

    public function testGivesUpAnUnreachableBrokerWithinThreeSeconds(): void
    {
        $startedAt = microtime(true);
        try {
            (new KafkaPublisher($this->clients('localhost:1'), new NativeClock()))
                ->publish(self::TOPIC, null, 'body', []);
            self::fail('The message was accepted.');
        } catch (TransportException) {
            // The client looks for expired messages once a second. Without its limit of two seconds
            // this takes the four seconds that the publisher waits at most.
            self::assertLessThan(3.5, microtime(true) - $startedAt);
        }
    }

    private function read(KafkaClientFactory $clients, string $body): Message
    {
        $consumer = $clients->createConsumer(
            self::TOPIC,
            static fn (KafkaConsumer $consumer, int $error, ?array $partitions = null) => $consumer
                ->assign($error === RD_KAFKA_RESP_ERR__ASSIGN_PARTITIONS ? $partitions : null),
            static fn () => null
        );
        $consumer->subscribe([self::TOPIC]);
        $deadline = microtime(true) + 30;
        while (microtime(true) < $deadline) {
            $message = $consumer->consume(500);
            if ($message->err === RD_KAFKA_RESP_ERR_NO_ERROR && $message->payload === $body) {
                $consumer->close();

                return $message;
            }
        }

        self::fail('The message did not arrive.');
    }

    private function clients(string $servers): KafkaClientFactory
    {
        return new KafkaClientFactory(new KafkaConfigurationFactory(
            $servers,
            'test-' . Uuid::v4(),
            '',
            '',
            '',
            '',
            '',
            new NullLogger()
        ));
    }
}
