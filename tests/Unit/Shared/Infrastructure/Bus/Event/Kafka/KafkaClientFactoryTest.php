<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event\Kafka;

use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaClientFactory;
use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaConfigurationFactory;
use App\Tests\Unit\UnitTestCase;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use RdKafka\KafkaConsumer;
use RdKafka\Producer;

final class KafkaClientFactoryTest extends UnitTestCase
{
    /** The settings of a topic are not in the dump: see tests/Integration/Shared/KafkaTest.php. */
    private const LOGIN = [
        'security.protocol' => 'sasl_ssl',
        'sasl.mechanisms' => 'SCRAM-SHA-512',
        'sasl.username' => 'user',
        'sasl.password' => 'password',
        'ssl.ca.location' => '/ca.crt',
    ];

    public function testConfiguresTheProducer(): void
    {
        $configuration = $this->configurationFactory(self::LOGIN)
            ->createForProducer(static fn () => null)
            ->dump();

        $this->assertSettings([
            ...self::LOGIN,
            'metadata.broker.list' => 'localhost:1',
            'client.id' => 'core-service',
            'ssl.endpoint.identification.algorithm' => 'https',
            'enable.idempotence' => 'true',
            'queue.buffering.max.ms' => '0',
        ], $configuration);
        self::assertArrayHasKey('dr_msg_cb', $configuration);
        self::assertArrayHasKey('log_cb', $configuration);
    }

    public function testConfiguresTheConsumer(): void
    {
        $configuration = $this->configurationFactory(self::LOGIN)
            ->createForConsumer('events', static fn () => null, static fn () => null)
            ->dump();

        $this->assertSettings([
            ...self::LOGIN,
            'metadata.broker.list' => 'localhost:1',
            'client.id' => 'core-service',
            'group.id' => 'core-service.events',
            'queued.max.messages.kbytes' => '2048',
            'enable.auto.commit' => 'false',
            'statistics.interval.ms' => '15000',
        ], $configuration);
        self::assertArrayHasKey('rebalance_cb', $configuration);
        self::assertArrayHasKey('stats_cb', $configuration);
        self::assertArrayHasKey('log_cb', $configuration);
    }

    public function testSendsNoPasswordWithoutEncryption(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->configurationFactory(['sasl.password' => 'password'])
            ->createForProducer(static fn () => null);
    }

    public function testCreatesClientsWithoutALogin(): void
    {
        $factory = new KafkaClientFactory($this->configurationFactory([]));

        self::assertInstanceOf(Producer::class, $factory->createProducer(static fn () => null));
        self::assertInstanceOf(KafkaConsumer::class, $factory->createConsumer(
            'events',
            static fn () => null,
            static fn () => null
        ));
    }

    public function testLogsAnUnreachableBroker(): void
    {
        $entries = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log')->willReturnCallback(
            static function (string $level, string $message, array $context) use (&$entries): void {
                self::assertNotSame('', $context['facility']);
                self::assertSame('kafka_client', $context['error_code']);
                $entries[] = $level . ' ' . $message . ': ' . $context['detail'];
            }
        );
        $producer = (new KafkaClientFactory($this->configurationFactory([], $logger)))
            ->createProducer(static fn () => null);

        for ($attempt = 0; $attempt < 50 && $entries === []; ++$attempt) {
            $producer->poll(100);
        }

        self::assertStringStartsWith(LogLevel::ERROR . ' The Kafka client reports a problem: ', $entries[0] ?? '');
        self::assertStringContainsString('localhost:1', $entries[0] ?? '');
    }

    /**
     * @param array<string, string> $expected
     * @param array<string, string> $configuration
     */
    private function assertSettings(array $expected, array $configuration): void
    {
        ksort($expected);
        $actual = array_intersect_key($configuration, $expected);
        ksort($actual);

        self::assertSame($expected, $actual);
    }

    /**
     * @param array<string, string> $login
     */
    private function configurationFactory(
        array $login,
        LoggerInterface $logger = new NullLogger()
    ): KafkaConfigurationFactory {
        return new KafkaConfigurationFactory(
            'localhost:1',
            'core-service',
            $login['security.protocol'] ?? '',
            $login['sasl.mechanisms'] ?? '',
            $login['sasl.username'] ?? '',
            $login['sasl.password'] ?? '',
            $login['ssl.ca.location'] ?? '',
            $logger
        );
    }
}
