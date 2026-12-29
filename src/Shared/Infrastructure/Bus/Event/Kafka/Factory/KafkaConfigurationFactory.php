<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka\Factory;

use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RdKafka\Conf;
use RdKafka\KafkaConsumer;
use RdKafka\Producer;
use SensitiveParameter;

/**
 * Turns the KAFKA_* settings into the configuration of a client.
 */
final readonly class KafkaConfigurationFactory
{
    private const STATISTICS_INTERVAL_MS = '15000';

    /** The default of 64 MiB for each topic is more than the memory of a worker. */
    private const PREFETCH_KBYTES = '2048';

    public function __construct(
        private string $bootstrapServers,
        private string $clientId,
        private string $securityProtocol,
        private string $saslMechanism,
        private string $saslUsername,
        #[SensitiveParameter]
        private string $saslPassword,
        private string $caFile,
        private LoggerInterface $logger
    ) {
    }

    /**
     * @param callable(Producer, \RdKafka\Message): void $onDelivery
     */
    public function createForProducer(callable $onDelivery): Conf
    {
        $configuration = $this->configuration([
            // Implies acks=all. A retry of the client itself writes no message twice.
            'enable.idempotence' => 'true',
            'message.timeout.ms' => (string) KafkaClientFactoryInterface::DELIVERY_TIMEOUT_MS,
            'queue.buffering.max.ms' => '0',
        ]);
        $configuration->setDrMsgCb($onDelivery);

        return $configuration;
    }

    /**
     * @param callable(KafkaConsumer, int, array<int, \RdKafka\TopicPartition>|null): void $onRebalance
     * @param callable(KafkaConsumer, string): void $onStatistics
     */
    public function createForConsumer(
        string $topic,
        callable $onRebalance,
        callable $onStatistics
    ): Conf {
        $configuration = $this->configuration([
            // One group for each topic: a change in one does not stop the others.
            'group.id' => sprintf('%s.%s', $this->clientId, $topic),
            'queued.max.messages.kbytes' => self::PREFETCH_KBYTES,
            'enable.auto.commit' => 'false',
            'auto.offset.reset' => 'earliest',
            'statistics.interval.ms' => self::STATISTICS_INTERVAL_MS,
        ]);
        $configuration->setRebalanceCb($onRebalance);
        $configuration->setStatsCb($onStatistics);

        return $configuration;
    }

    /**
     * @param array<string, string> $settings
     */
    private function configuration(array $settings): Conf
    {
        $this->refuseAPasswordWithoutEncryption();

        $configuration = new Conf();
        // Without it the library writes plain text to stderr, past the JSON log.
        $configuration->setLogCb($this->log(...));
        $configured = array_filter([
            'bootstrap.servers' => $this->bootstrapServers,
            'client.id' => $this->clientId,
            'security.protocol' => $this->securityProtocol,
            'sasl.mechanism' => $this->saslMechanism,
            'sasl.username' => $this->saslUsername,
            'sasl.password' => $this->saslPassword,
            'ssl.ca.location' => $this->caFile,
            'ssl.endpoint.identification.algorithm' => 'https',
            ...$settings,
        ], static fn (string $value): bool => $value !== '');
        foreach ($configured as $name => $value) {
            $configuration->set($name, $value);
        }

        return $configuration;
    }

    private function refuseAPasswordWithoutEncryption(): void
    {
        if ($this->saslPassword !== '' && $this->securityProtocol !== 'sasl_ssl') {
            throw new InvalidArgumentException(
                'KAFKA_SASL_PASSWORD needs KAFKA_SECURITY_PROTOCOL=sasl_ssl.'
            );
        }
    }

    private function log(object $_client, int $level, string $facility, string $message): void
    {
        $this->logger->log(
            $level <= LOG_ERR ? LogLevel::ERROR : LogLevel::WARNING,
            'The Kafka client reports a problem',
            ['error_code' => 'kafka_client', 'facility' => $facility, 'detail' => $message]
        );
    }
}
