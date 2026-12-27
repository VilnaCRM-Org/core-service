<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaClientFactoryInterface;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaPublisher;
use App\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use RdKafka\Message;
use RdKafka\Producer;
use RdKafka\ProducerTopic;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Exception\TransportException;

final class KafkaPublisherTest extends UnitTestCase
{
    private MockClock $clock;
    private KafkaClientFactoryInterface&MockObject $factory;
    private KafkaPublisher $publisher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new MockClock('2026-12-25 12:00:00');
        $this->factory = $this->createMock(KafkaClientFactoryInterface::class);
        $this->publisher = new KafkaPublisher($this->factory, $this->clock);
    }

    public function testSendsTheMessageAndWaitsForTheBroker(): void
    {
        $topic = $this->createMock(ProducerTopic::class);
        $topic->expects(self::exactly(2))->method('producev')
            ->with(RD_KAFKA_PARTITION_UA, 0, 'body', 'key', ['type' => 'event']);
        $producer = $this->producer($topic);
        $producer->expects(self::exactly(2))->method('flush')->with(4000)
            ->willReturn(RD_KAFKA_RESP_ERR_NO_ERROR);
        $this->factory->expects(self::once())->method('createProducer')->willReturn($producer);

        $this->publisher->publish('events', 'key', 'body', ['type' => 'event']);
        $this->publisher->publish('events', 'key', 'body', ['type' => 'event']);
    }

    public function testFailsWhenTheBrokerDoesNotAnswer(): void
    {
        $producer = $this->producer($this->createMock(ProducerTopic::class));
        $producer->method('flush')->willReturn(RD_KAFKA_RESP_ERR__TIMED_OUT);
        $producer->expects(self::once())->method('purge')
            ->with(RD_KAFKA_PURGE_F_QUEUE | RD_KAFKA_PURGE_F_INFLIGHT);
        $this->factory->method('createProducer')->willReturn($producer);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage(rd_kafka_err2str(RD_KAFKA_RESP_ERR__TIMED_OUT));

        $this->publisher->publish('events', null, 'body', []);
    }

    public function testFailsWhenTheBrokerRefusesTheMessage(): void
    {
        $this->factory->method('createProducer')->willReturnCallback(
            fn (callable $onDelivery): Producer => $this->reportingProducer(
                $onDelivery,
                RD_KAFKA_RESP_ERR_TOPIC_AUTHORIZATION_FAILED
            )
        );

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage(
            rd_kafka_err2str(RD_KAFKA_RESP_ERR_TOPIC_AUTHORIZATION_FAILED)
        );

        $this->publisher->publish('events', null, 'body', []);
    }

    public function testDeliveryReportWithoutAnErrorIsASuccess(): void
    {
        $this->factory->expects(self::once())->method('createProducer')->willReturnCallback(
            fn (callable $onDelivery): Producer => $this->reportingProducer(
                $onDelivery,
                RD_KAFKA_RESP_ERR_NO_ERROR
            )
        );

        $this->publisher->publish('events', null, 'body', []);
    }

    public function testAsksTheBrokerAgainOnlyTenSecondsAfterAFailure(): void
    {
        $broken = $this->producer($this->createMock(ProducerTopic::class));
        $broken->method('flush')->willReturn(RD_KAFKA_RESP_ERR__TIMED_OUT);
        $working = $this->producer($this->createMock(ProducerTopic::class));
        $working->expects(self::once())->method('flush')->willReturn(RD_KAFKA_RESP_ERR_NO_ERROR);
        $this->factory->expects(self::exactly(2))->method('createProducer')
            ->willReturnOnConsecutiveCalls($broken, $working);

        self::assertStringContainsString('did not take', $this->failure());
        $this->clock->sleep(9);
        self::assertStringContainsString('a moment ago', $this->failure());
        $this->clock->sleep(1);
        $this->publisher->publish('events', null, 'body', []);
    }

    private function failure(): string
    {
        try {
            $this->publisher->publish('events', null, 'body', []);
        } catch (TransportException $exception) {
            return $exception->getMessage();
        }

        self::fail('The publisher reported no failure.');
    }

    private function producer(ProducerTopic $topic): Producer&MockObject
    {
        $producer = $this->createMock(Producer::class);
        $producer->method('newTopic')->with('events')->willReturn($topic);

        return $producer;
    }

    private function reportingProducer(callable $onDelivery, int $error): Producer
    {
        $producer = $this->producer($this->createMock(ProducerTopic::class));
        $producer->method('flush')->willReturnCallback(
            static function () use ($onDelivery, $producer, $error): int {
                $message = new Message();
                $message->err = $error;
                $onDelivery($producer, $message);

                return RD_KAFKA_RESP_ERR_NO_ERROR;
            }
        );

        return $producer;
    }
}
