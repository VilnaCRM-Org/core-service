<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Application\Observability\Factory\RetryStrategyMetricFactory;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaClientFactoryInterface;
use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaTransportFactory;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaLagReporter;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaPublisher;
use App\Shared\Infrastructure\Resolver\KafkaMessageKeyResolver;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\NullLogger;
use RdKafka\KafkaConsumer;
use RdKafka\Message;
use RdKafka\Producer;
use RdKafka\ProducerTopic;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

final class KafkaTransportTest extends UnitTestCase
{
    private KafkaClientFactoryInterface&MockObject $clients;
    private SerializerInterface&MockObject $serializer;
    private KafkaTransportFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clients = $this->createMock(KafkaClientFactoryInterface::class);
        $this->serializer = $this->createMock(SerializerInterface::class);
        $clock = new MockClock();
        $metrics = new BusinessMetricsEmitterSpy();
        $this->factory = new KafkaTransportFactory(
            $this->clients,
            new KafkaPublisher($this->clients, $clock),
            new KafkaMessageKeyResolver(),
            new KafkaLagReporter($metrics),
            new NullLogger(),
            $metrics,
            new RetryStrategyMetricFactory(),
            $clock
        );
    }

    public function testSupportsOnlyKafka(): void
    {
        self::assertTrue($this->factory->supports('kafka://events', []));
        self::assertFalse($this->factory->supports('sync://kafka://events', []));
    }

    public function testRefusesADsnWithMoreThanATopic(): void
    {
        foreach (['kafka://', 'kafka://user:secret@host/events', "kafka://events\n"] as $dsn) {
            try {
                $this->factory->createTransport($dsn, [], $this->serializer);
                self::fail('The DSN was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringNotContainsString('secret', $exception->getMessage());
            }
        }
    }

    public function testSendsTheEncodedMessageToItsTopic(): void
    {
        $envelope = new Envelope(new \stdClass());
        $this->serializer->method('encode')->with($envelope)
            ->willReturn(['body' => 'body', 'headers' => ['type' => 'x']], ['body' => 'body']);
        $sent = $this->expectMessages('core.events.v1');

        $transport = $this->factory->createTransport('kafka://core.events.v1', [], $this->serializer);

        self::assertSame($envelope, $transport->send($envelope));
        self::assertSame($envelope, $transport->send($envelope));
        self::assertSame([['body', null, ['type' => 'x']], ['body', null, []]], (array) $sent);
    }

    public function testReadsAndCommitsItsTopic(): void
    {
        $message = $this->message();
        $consumer = $this->createMock(KafkaConsumer::class);
        $consumer->method('consume')->willReturn($message);
        $consumer->expects(self::exactly(2))->method('commit')->with($message);
        $this->clients->method('createConsumer')->with('events')->willReturn($consumer);
        $this->serializer->method('decode')->willReturn(new Envelope(new \stdClass()));
        $transport = $this->factory->createTransport('kafka://events', [], $this->serializer);

        $received = 0;
        foreach ($transport->get() as $envelope) {
            ++$received;
            $transport->ack($envelope);
            $transport->reject($envelope);
        }
        self::assertSame(1, $received);
    }

    public function testSendsUndecodableMessagesToTheDeadLetterTopicOfItsOptions(): void
    {
        $consumer = $this->createMock(KafkaConsumer::class);
        $consumer->method('consume')->willReturn($this->message());
        $this->clients->method('createConsumer')->willReturn($consumer);
        $this->serializer->method('decode')
            ->willThrowException(new MessageDecodingFailedException('bad'));
        $sent = $this->expectMessages('dead');

        $options = ['dead_letter_topic' => 'dead'];
        $transport = $this->factory->createTransport('kafka://events', $options, $this->serializer);

        self::assertSame([], [...$transport->get()]);
        self::assertCount(1, $sent);
    }

    /**
     * @return \ArrayObject<int, array{string, string|null, array<string, string>}>
     */
    private function expectMessages(string $topicName): \ArrayObject
    {
        $sent = new \ArrayObject();
        $topic = $this->createMock(ProducerTopic::class);
        $topic->method('producev')->willReturnCallback(
            static function (int $_partition, int $_flags, string $body, ?string $key, array $headers) use ($sent): void {
                $sent->append([$body, $key, $headers]);
            }
        );
        $producer = $this->createMock(Producer::class);
        $producer->method('newTopic')->with($topicName)->willReturn($topic);
        $producer->method('flush')->willReturn(RD_KAFKA_RESP_ERR_NO_ERROR);
        $this->clients->method('createProducer')->willReturn($producer);

        return $sent;
    }

    private function message(): Message
    {
        $message = new Message();
        $message->headers = ['type' => DomainEventEnvelope::class];
        $message->err = RD_KAFKA_RESP_ERR_NO_ERROR;
        $message->topic_name = 'events';
        $message->partition = 0;
        $message->offset = 0;
        $message->timestamp = 0;
        $message->payload = 'body';

        return $message;
    }
}
