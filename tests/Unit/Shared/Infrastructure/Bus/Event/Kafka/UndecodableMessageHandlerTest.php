<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Application\Observability\Factory\RetryStrategyMetricFactory;
use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaClientFactoryInterface;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaPublisher;
use App\Shared\Infrastructure\Bus\Event\Kafka\UndecodableMessageHandler;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use Psr\Log\LoggerInterface;
use RdKafka\Message;
use RdKafka\Producer;
use RdKafka\ProducerTopic;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;

final class UndecodableMessageHandlerTest extends UnitTestCase
{
    public function testKeepsTheMessageAsItIsInTheDeadLetters(): void
    {
        $topic = $this->createMock(ProducerTopic::class);
        $topic->expects(self::once())->method('producev')
            ->with(RD_KAFKA_PARTITION_UA, 0, 'secret', 'key', ['a' => 'b']);
        $producer = $this->createMock(Producer::class);
        $producer->method('newTopic')->with('dead')->willReturn($topic);
        $producer->method('flush')->willReturn(RD_KAFKA_RESP_ERR_NO_ERROR);
        $metrics = new BusinessMetricsEmitterSpy();

        $this->handler('dead', $producer, $this->expectedLog('dead'), $metrics)
            ->handle($this->message(), new MessageDecodingFailedException('secret'));

        $dimensions = $metrics->emitted()->all()[0]->dimensions()->values();
        self::assertSame('Undecodable', $dimensions->get('MessageType'));
        self::assertSame('MessageDecodingFailedException', $dimensions->get('ExceptionType'));
    }

    public function testOnlyReportsTheMessageWithoutADeadLetterTopic(): void
    {
        $producer = $this->createMock(Producer::class);
        $producer->expects(self::never())->method('newTopic');
        $metrics = new BusinessMetricsEmitterSpy();

        $this->handler('', $producer, $this->expectedLog(''), $metrics)
            ->handle($this->message(), new MessageDecodingFailedException('secret'));

        self::assertSame(0, $metrics->count());
    }

    private function expectedLog(string $deadLetterTopic): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(
            'A message that cannot be decoded was taken out of its topic',
            [
                'error_code' => 'message_undecodable',
                'topic' => 'events',
                'partition' => 1,
                'offset' => 7,
                'dead_letter_topic' => $deadLetterTopic,
                'exception_class' => MessageDecodingFailedException::class,
            ]
        );

        return $logger;
    }

    private function handler(
        string $deadLetterTopic,
        Producer $producer,
        LoggerInterface $logger,
        BusinessMetricsEmitterSpy $metrics
    ): UndecodableMessageHandler {
        $factory = $this->createMock(KafkaClientFactoryInterface::class);
        $factory->method('createProducer')->willReturn($producer);

        return new UndecodableMessageHandler(
            $deadLetterTopic,
            new KafkaPublisher($factory, new MockClock()),
            $logger,
            $metrics,
            new RetryStrategyMetricFactory()
        );
    }

    private function message(): Message
    {
        $message = new Message();
        $message->topic_name = 'events';
        $message->partition = 1;
        $message->offset = 7;
        $message->key = 'key';
        $message->payload = 'secret';
        $message->headers = ['a' => 'b'];

        return $message;
    }
}
