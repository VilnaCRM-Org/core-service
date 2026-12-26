<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared;

use App\Core\Customer\Domain\Event\CustomerCreatedEvent;
use App\Shared\Application\Observability\Factory\RetryStrategyMetricFactory;
use App\Shared\Application\Observability\Metric\BusinessMetric;
use App\Shared\Infrastructure\Bus\Event\Async\DomainEventEnvelope;
use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaClientFactory;
use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaConfigurationFactory;
use App\Shared\Infrastructure\Bus\Event\Kafka\Factory\KafkaTransportFactory;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaLagReporter;
use App\Shared\Infrastructure\Bus\Event\Kafka\KafkaPublisher;
use App\Shared\Infrastructure\Resolver\KafkaMessageKeyResolver;
use App\Tests\Support\Kafka\ClosingKafkaClientFactory;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use Doctrine\DBAL\Connection;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Uid\Uuid;

/**
 * From the sender through the broker of the compose stack to the effect in the database.
 */
final class KafkaDeliveryTest extends KernelTestCase
{
    /** No worker reads the dead letters, so nobody else handles these messages. */
    private const TOPIC = 'core.events.v1.dlq';

    private const DSN_VARIABLE = 'DOMAIN_EVENTS_TRANSPORT_DSN';

    private BusinessMetricsEmitterSpy $metrics;
    private string $eventId;
    private ClosingKafkaClientFactory $clients;
    private string $previousDsn;

    protected function setUp(): void
    {
        parent::setUp();
        // Only messages from Kafka are claimed; the other transports hand them over once.
        $this->previousDsn = $_ENV[self::DSN_VARIABLE];
        $_ENV[self::DSN_VARIABLE] = 'kafka://' . self::TOPIC;
        self::bootKernel();
        $this->metrics = self::getContainer()->get(BusinessMetricsEmitterSpy::class);
        $this->eventId = (string) Uuid::v7();
        $this->clients = new ClosingKafkaClientFactory(
            new KafkaClientFactory(new KafkaConfigurationFactory(
                'kafka:9092',
                'test-' . Uuid::v4(),
                '',
                '',
                '',
                '',
                '',
                new NullLogger()
            ))
        );
    }

    protected function tearDown(): void
    {
        self::getContainer()->get(Connection::class)->executeStatement(
            'DELETE FROM processed_messages WHERE message_id = ?',
            [$this->eventId]
        );
        $_ENV[self::DSN_VARIABLE] = $this->previousDsn;
        $this->clients->closeConsumer();
        parent::tearDown();
    }

    public function testAnEventThatArrivesTwiceHasOneEffect(): void
    {
        $transport = $this->transport();
        $transport->send($this->event());
        $transport->send($this->event());

        foreach ([1, 2] as $_delivery) {
            $envelope = $this->receive($transport);
            self::getContainer()->get('messenger.bus.default')->dispatch(
                $envelope->with(new ReceivedStamp('domain-events'))
            );
            $transport->ack($envelope);
        }

        self::assertCount(1, array_filter(
            $this->metrics->emitted()->all(),
            static fn (BusinessMetric $metric): bool => $metric->name() === 'CustomersCreated'
        ));
    }

    public function testAMessageWithoutAnAckArrivesAgain(): void
    {
        $this->transport()->send($this->event());
        $this->receive($this->transport());
        $this->clients->closeConsumer();

        $envelope = $this->receive($this->transport());

        self::assertSame($this->eventId, $envelope->getMessage()->eventId());
    }

    public function testADelayedMessageHoldsBackTheNextOne(): void
    {
        $transport = $this->transport();
        $sentAt = microtime(true);
        $transport->send($this->event()->with(new DelayStamp(3000)));
        $transport->send($this->event());

        $first = $this->receive($transport);
        self::assertGreaterThan(2.9, microtime(true) - $sentAt);
        self::assertInstanceOf(DelayStamp::class, $first->last(DelayStamp::class));

        self::assertNull($this->receive($transport)->last(DelayStamp::class));
    }

    private function event(): Envelope
    {
        return new Envelope(new DomainEventEnvelope(
            CustomerCreatedEvent::class,
            ['customer_id' => (string) new Ulid(), 'customer_email' => 'kafka@example.com'],
            $this->eventId,
            '2026-01-01T00:00:00+00:00'
        ));
    }

    private function receive(TransportInterface $transport): Envelope
    {
        $deadline = microtime(true) + 30;
        while (microtime(true) < $deadline) {
            foreach ($transport->get() as $envelope) {
                if ($envelope->getMessage()->eventId() === $this->eventId) {
                    return $envelope;
                }
            }
            usleep(1000);
        }

        self::fail('The message did not arrive.');
    }

    /**
     * A new consumer of the same group.
     */
    private function transport(): TransportInterface
    {
        $clock = new NativeClock();

        return (new KafkaTransportFactory(
            $this->clients,
            new KafkaPublisher($this->clients, $clock),
            new KafkaMessageKeyResolver(),
            new KafkaLagReporter($this->metrics),
            new NullLogger(),
            $this->metrics,
            new RetryStrategyMetricFactory(),
            $clock
        ))->createTransport(
            'kafka://' . self::TOPIC,
            [],
            self::getContainer()->get('messenger.transport.symfony_serializer')
        );
    }
}
