<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka\Factory;

use App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface;
use App\Shared\Application\Observability\Factory\RetryStrategyMetricFactory;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaLagReporter;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaPublisher;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaReceiver;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaTransport;
use App\Shared\Infrastructure\Bus\Event\Kafka\UndecodableMessageHandler;
use App\Shared\Infrastructure\Bus\Event\Kafka\Validator\KafkaMessageTypeValidator;
use App\Shared\Infrastructure\Resolver\KafkaMessageKeyResolver;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Exception\InvalidArgumentException;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportFactoryInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * Creates the transport of a DSN `kafka://<topic>`. The brokers and the login are the KAFKA_*
 * settings, so no DSN holds a password.
 *
 * @implements TransportFactoryInterface<KafkaTransport>
 */
final readonly class KafkaTransportFactory implements TransportFactoryInterface
{
    private const DSN = '~^kafka://(?<topic>[a-zA-Z0-9._-]+)$~D';

    public function __construct(
        private KafkaClientFactoryInterface $clientFactory,
        private KafkaPublisher $publisher,
        private KafkaMessageKeyResolver $keyResolver,
        private KafkaLagReporter $lagReporter,
        private LoggerInterface $logger,
        private BusinessMetricsEmitterInterface $metricsEmitter,
        private RetryStrategyMetricFactory $metricFactory,
        private ClockInterface $clock
    ) {
    }

    /**
     * @param array<string, string|bool|int> $options
     */
    public function supports(#[\SensitiveParameter] string $dsn, array $options): bool
    {
        return str_starts_with($dsn, 'kafka://');
    }

    /**
     * @param array<string, string|bool|int> $options
     */
    public function createTransport(
        #[\SensitiveParameter]
        string $dsn,
        array $options,
        SerializerInterface $serializer
    ): TransportInterface {
        if (preg_match(self::DSN, $dsn, $matches) !== 1) {
            throw new InvalidArgumentException('A Kafka DSN has the form kafka://<topic>.');
        }

        return new KafkaTransport(
            $matches['topic'],
            $this->publisher,
            $this->createReceiver($matches['topic'], $options, $serializer),
            $serializer,
            $this->keyResolver
        );
    }

    /**
     * @param array<string, string|bool|int> $options
     */
    private function createReceiver(
        string $topic,
        array $options,
        SerializerInterface $serializer
    ): KafkaReceiver {
        return new KafkaReceiver(
            $topic,
            $this->clientFactory,
            $serializer,
            new KafkaMessageTypeValidator(),
            new UndecodableMessageHandler(
                (string) ($options['dead_letter_topic'] ?? ''),
                $this->publisher,
                $this->logger,
                $this->metricsEmitter,
                $this->metricFactory
            ),
            $this->lagReporter,
            $this->clock
        );
    }
}
