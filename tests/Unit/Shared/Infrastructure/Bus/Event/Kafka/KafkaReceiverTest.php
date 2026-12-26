<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Application\Observability\Factory\RetryStrategyMetricFactory;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaClientFactoryInterface;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaLagReporter;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaMessageStamp;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaPublisher;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaReceiver;
use App\Shared\Infrastructure\Bus\Event\Kafka\UndecodableMessageHandler;
use App\Shared\Infrastructure\Bus\Event\Kafka\Validator\KafkaMessageTypeValidator;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\NullLogger;
use RdKafka\KafkaConsumer;
use RdKafka\Message;
use RdKafka\TopicPartition;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\InvalidMessageSignatureException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

final class KafkaReceiverTest extends UnitTestCase
{
    private MockClock $clock;
    private KafkaConsumer&MockObject $consumer;
    private SerializerInterface&MockObject $serializer;
    private BusinessMetricsEmitterSpy $metrics;
    private KafkaReceiver $receiver;
    private ?\Closure $onRebalance = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new MockClock('2026-12-25 12:00:00');
        $this->consumer = $this->createMock(KafkaConsumer::class);
        $this->serializer = $this->createMock(SerializerInterface::class);
        $this->metrics = new BusinessMetricsEmitterSpy();
        $factory = $this->createMock(KafkaClientFactoryInterface::class);
        $factory->method('createConsumer')->willReturnCallback(
            function (string $topic, callable $onRebalance): KafkaConsumer {
                self::assertSame('events', $topic);
                $this->onRebalance = $onRebalance(...);

                return $this->consumer;
            }
        );
        $this->receiver = new KafkaReceiver(
            'events',
            $factory,
            $this->serializer,
            new KafkaMessageTypeValidator(),
            new UndecodableMessageHandler(
                '',
                new KafkaPublisher($factory, $this->clock),
                new NullLogger(),
                $this->metrics,
                new RetryStrategyMetricFactory()
            ),
            new KafkaLagReporter($this->metrics),
            $this->clock
        );
    }

    public function testReturnsAMessageAndCommitsItOnAck(): void
    {
        $message = $this->message();
        $this->consumer->expects(self::once())->method('subscribe')->with(['events']);
        $this->consumer->method('consume')->with(0)->willReturn($message);
        $this->serializer->method('decode')
            ->with(['body' => 'body', 'headers' => ['type' => DomainEventEnvelope::class]])
            ->willReturn(new Envelope(new \stdClass()));
        $this->consumer->expects(self::exactly(2))->method('commit')->with($message);

        [$envelope] = $this->receiver->get();
        self::assertSame($message, $envelope->last(KafkaMessageStamp::class)?->getMessage());

        $this->receiver->ack($envelope);
        $this->receiver->reject($envelope);
    }

    public function testReturnsAMessageAtOnceWhenTheClockOfTheBrokerIsAhead(): void
    {
        $message = $this->message();
        $message->timestamp += 60000;
        $this->consumer->method('consume')->willReturn($message);
        $this->consumer->expects(self::never())->method('pausePartitions');
        $this->serializer->method('decode')->willReturn(new Envelope(new \stdClass()));

        self::assertCount(1, $this->receiver->get());
    }

    public function testReturnsNothingWhileThereIsNothingToRead(): void
    {
        $errors = [
            RD_KAFKA_RESP_ERR__TIMED_OUT,
            RD_KAFKA_RESP_ERR__PARTITION_EOF,
            RD_KAFKA_RESP_ERR__TRANSPORT,
            RD_KAFKA_RESP_ERR__ALL_BROKERS_DOWN,
            RD_KAFKA_RESP_ERR__MAX_POLL_EXCEEDED,
        ];
        $this->consumer->method('consume')->willReturnOnConsecutiveCalls(
            ...array_map($this->errorMessage(...), $errors)
        );

        foreach ($errors as $_error) {
            self::assertSame([], $this->receiver->get());
        }
    }

    public function testReportsEveryOtherError(): void
    {
        $this->consumer->method('consume')
            ->willReturn($this->errorMessage(RD_KAFKA_RESP_ERR_TOPIC_AUTHORIZATION_FAILED));

        $this->expectException(TransportException::class);
        $this->expectExceptionCode(RD_KAFKA_RESP_ERR_TOPIC_AUTHORIZATION_FAILED);

        $this->receiver->get();
    }

    /**
     * @return iterable<string, array{\Throwable}>
     */
    public function decoderFailures(): iterable
    {
        yield 'no message' => [new MessageDecodingFailedException('bad')];
        yield 'an array instead of an object' => [new \TypeError('bad')];
        yield 'no signature' => [new InvalidMessageSignatureException('bad')];
    }

    /**
     * @dataProvider decoderFailures
     */
    public function testTakesAnUndecodableMessageOutOfTheTopic(\Throwable $failure): void
    {
        $message = $this->message();
        $this->consumer->method('consume')->willReturn($message);
        $this->serializer->method('decode')
            ->willThrowException($failure);
        $this->consumer->expects(self::once())->method('commit')->with($message);

        self::assertSame([], $this->receiver->get());
    }

    public function testHoldsADelayedMessageBackAndPausesItsPartition(): void
    {
        $this->receiveDelayedMessage();
        $this->consumer->expects(self::once())->method('resumePartitions')
            ->with(self::callback($this->isPartitionTwo(...)));

        self::assertSame([], $this->receiver->get());
        $this->clock->sleep(4.999);
        self::assertSame([], $this->receiver->get());
        $this->clock->sleep(0.001);
        self::assertCount(1, $this->receiver->get());
        self::assertSame([], $this->receiver->get());
    }

    public function testCreatesNothingFromAForeignClass(): void
    {
        $message = $this->message();
        $message->headers = ['type' => \PDO::class];
        $this->consumer->method('consume')->willReturn($message);
        $this->serializer->expects(self::never())->method('decode');
        $this->consumer->expects(self::once())->method('commit')->with($message);

        self::assertSame([], $this->receiver->get());
    }

    public function testCreatesNothingWithoutHeaders(): void
    {
        $message = new Message();
        $message->err = RD_KAFKA_RESP_ERR_NO_ERROR;
        $message->payload = 'body';
        $message->topic_name = 'events';
        $message->partition = 2;
        $message->offset = 7;
        $this->consumer->method('consume')->willReturn($message);
        $this->serializer->expects(self::never())->method('decode');

        self::assertSame([], $this->receiver->get());
    }

    public function testNoDelayIsLongerThanFiveMinutes(): void
    {
        $this->receiveDelayedMessage(1000000000);

        self::assertSame([], $this->receiver->get());
        $this->clock->sleep(299.999);
        self::assertSame([], $this->receiver->get());
        $this->clock->sleep(0.001);
        self::assertCount(1, $this->receiver->get());
    }

    public function testForgetsAWaitingMessageWhenThePartitionsMove(): void
    {
        $this->receiveDelayedMessage();
        $partitions = [new TopicPartition('events', 2)];
        $assigned = [];
        $this->consumer->method('assign')->willReturnCallback(
            static function (?array $partitions = null) use (&$assigned): void {
                $assigned[] = $partitions;
            }
        );
        $this->consumer->expects(self::once())->method('resumePartitions')->with($partitions);

        self::assertSame([], $this->receiver->get());
        ($this->onRebalance)($this->consumer, RD_KAFKA_RESP_ERR__REVOKE_PARTITIONS, $partitions);
        ($this->onRebalance)($this->consumer, RD_KAFKA_RESP_ERR__ASSIGN_PARTITIONS, $partitions);
        $this->clock->sleep(60);

        self::assertSame([], $this->receiver->get());
        self::assertSame([null, $partitions], $assigned);
    }

    private function receiveDelayedMessage(int $delay = 5000): void
    {
        $this->consumer->method('consume')->willReturnOnConsecutiveCalls(
            $this->message(),
            ...array_fill(0, 5, $this->errorMessage(RD_KAFKA_RESP_ERR__TIMED_OUT))
        );
        $this->consumer->expects(self::once())->method('pausePartitions')
            ->with(self::callback($this->isPartitionTwo(...)));
        $this->serializer->method('decode')
            ->willReturn(new Envelope(new \stdClass(), [new DelayStamp($delay)]));
    }

    /**
     * @param array<TopicPartition> $partitions
     */
    private function isPartitionTwo(array $partitions): bool
    {
        return count($partitions) === 1
            && $partitions[0]->getTopic() === 'events'
            && $partitions[0]->getPartition() === 2;
    }

    private function message(): Message
    {
        $message = new Message();
        $message->err = RD_KAFKA_RESP_ERR_NO_ERROR;
        $message->payload = 'body';
        $message->headers = ['type' => DomainEventEnvelope::class];
        $message->topic_name = 'events';
        $message->partition = 2;
        $message->offset = 7;
        $message->timestamp = (int) $this->clock->now()->format('Uv');

        return $message;
    }

    private function errorMessage(int $error): Message
    {
        $message = new Message();
        $message->err = $error;

        return $message;
    }
}
