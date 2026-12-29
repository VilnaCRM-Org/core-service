<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface;
use App\Shared\Application\Observability\Factory\RetryStrategyMetricFactory;
use Psr\Log\LoggerInterface;
use RdKafka\Message;
use Throwable;

/**
 * Moves a message that nobody can read to the dead letters as it is, so that it does not stop the
 * messages behind it.
 */
final readonly class UndecodableMessageHandler
{
    /**
     * @param string $deadLetterTopic empty when the source has none, then the message is only skipped
     */
    public function __construct(
        private string $deadLetterTopic,
        private KafkaPublisher $publisher,
        private LoggerInterface $logger,
        private BusinessMetricsEmitterInterface $metricsEmitter,
        private RetryStrategyMetricFactory $metricFactory
    ) {
    }

    public function handle(Message $message, Throwable $exception): void
    {
        if ($this->deadLetterTopic !== '') {
            $this->publisher->publish(
                $this->deadLetterTopic,
                $message->key,
                (string) $message->payload,
                $message->headers ?? []
            );
            $this->metricsEmitter->emit(
                $this->metricFactory->dlqRouting('Undecodable', $exception::class)
            );
        }

        // The place, not the payload: it can hold personal data.
        $this->logger->error('A message that cannot be decoded was taken out of its topic', [
            'error_code' => 'message_undecodable',
            'topic' => $message->topic_name,
            'partition' => $message->partition,
            'offset' => $message->offset,
            'dead_letter_topic' => $this->deadLetterTopic,
            'exception_class' => $exception::class,
        ]);
    }
}
