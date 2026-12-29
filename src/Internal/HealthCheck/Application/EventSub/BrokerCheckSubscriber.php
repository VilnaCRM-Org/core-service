<?php

declare(strict_types=1);

namespace App\Internal\HealthCheck\Application\EventSub;

use App\Internal\HealthCheck\Domain\Event\HealthCheckEvent;
use App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface;
use App\Shared\Application\Observability\Metric\MessagingBrokerUpMetric;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Reports whether the message broker accepts connections. The service answers requests without
 * the broker, so an outage is a degraded state and never fails the health check.
 */
#[AsEventListener(event: HealthCheckEvent::class, method: 'onHealthCheck')]
final class BrokerCheckSubscriber extends BaseHealthCheckSubscriber
{
    private const TIMEOUT_SECONDS = 0.5;

    /**
     * @param string $brokerAddress host:port, or an empty string without a broker
     */
    public function __construct(
        private readonly string $brokerAddress,
        private readonly BusinessMetricsEmitterInterface $metricsEmitter,
        private readonly LoggerInterface $logger
    ) {
    }

    public function onHealthCheck(HealthCheckEvent $event): void
    {
        if ($this->brokerAddress === '') {
            return;
        }

        $error = $this->connectionError();
        $this->metricsEmitter->emit(new MessagingBrokerUpMetric($error === null));

        if ($error !== null) {
            $this->logger->warning('Health check degraded: the message broker is unreachable', [
                'error_code' => 'broker_unreachable',
                'detail' => $error,
            ]);
        }
    }

    private function connectionError(): ?string
    {
        $errorMessage = '';
        // PHP also raises a warning, which Symfony would turn into an exception.
        set_error_handler(static fn (): bool => true);
        $connection = stream_socket_client(
            $this->brokerAddress,
            $errorCode,
            $errorMessage,
            self::TIMEOUT_SECONDS
        );
        restore_error_handler();

        if ($connection === false) {
            return $errorMessage;
        }

        fclose($connection);

        return null;
    }
}
