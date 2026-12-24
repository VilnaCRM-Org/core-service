<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Factory;

use App\Core\Customer\Application\Metric\CustomersCreatedMetric;
use App\Core\Customer\Application\Metric\CustomersDeletedMetric;
use App\Core\Customer\Application\Metric\CustomersUpdatedMetric;
use App\Shared\Application\Observability\Metric\BusinessMetric;
use App\Shared\Application\Observability\Metric\CacheHitMetric;
use App\Shared\Application\Observability\Metric\CacheMissMetric;
use App\Shared\Application\Observability\Metric\CacheRefreshFailedMetric;
use App\Shared\Application\Observability\Metric\DlqRoutingMetric;
use App\Shared\Application\Observability\Metric\EndpointInvocationsMetric;
use App\Shared\Application\Observability\Metric\EventSubscriberFailureMetric;
use App\Shared\Application\Observability\Metric\MessagingBrokerUpMetric;
use App\Shared\Application\Observability\Metric\MessagingDispatchFailureMetric;
use App\Shared\Application\Observability\Metric\RetryAttemptMetric;
use App\Shared\Application\Observability\Metric\ValueObject\MetricUnit;
use App\Shared\Infrastructure\Observability\Factory\PrometheusSampleFactory;
use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;
use App\Tests\Unit\Shared\Application\Observability\Metric\TestPathMetric;
use App\Tests\Unit\UnitTestCase;
use InvalidArgumentException;

final class PrometheusSampleFactoryTest extends UnitTestCase
{
    public function testTranslatesEveryMetric(): void
    {
        foreach ($this->metrics() as $case => [$metric, $name, $labels]) {
            self::assertEquals(
                new PrometheusSample($name, 'counter', $labels, 1),
                (new PrometheusSampleFactory())->create($metric),
                $case
            );
        }
    }

    public function testAMetricWithoutUnitIsAGauge(): void
    {
        self::assertEquals(
            new PrometheusSample('messaging_broker_up', 'gauge', [], 1),
            (new PrometheusSampleFactory())->create(new MessagingBrokerUpMetric(true))
        );
    }

    public function testRefusesAUnitWithoutPrometheusType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The unit Seconds of the metric Custom has no Prometheus type.');

        (new PrometheusSampleFactory())->create(new TestPathMetric(MetricUnit::SECONDS));
    }

    public function testRefusesALabelThatIsNotAllowed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'The dimension Path of the metric Custom is not an allowed label.'
        );

        (new PrometheusSampleFactory())->create(new TestPathMetric(MetricUnit::COUNT));
    }

    /**
     * @return iterable<string, array{BusinessMetric, string, array<string, string>}>
     */
    private function metrics(): iterable
    {
        $customer = static fn (string $operation): array => [
            'endpoint' => 'Customer',
            'operation' => $operation,
        ];
        $message = ['message_type' => 'Envelope', 'exception_type' => 'RuntimeException'];
        yield 'created' => [new CustomersCreatedMetric(), 'customers_created_total', $customer('create')];
        yield 'updated' => [new CustomersUpdatedMetric(), 'customers_updated_total', $customer('update')];
        yield 'deleted' => [new CustomersDeletedMetric(), 'customers_deleted_total', $customer('delete')];
        yield 'endpoint' => [
            new EndpointInvocationsMetric('Customer', 'get'),
            'endpoint_invocations_total',
            $customer('get'),
        ];
        yield 'cache hit' => [
            new CacheHitMetric('customer', 'detail'),
            'cache_hits_total',
            ['context' => 'customer', 'cache_family' => 'detail', 'source' => 'read', 'result' => 'hit'],
        ];
        yield 'cache miss' => [
            new CacheMissMetric('customer', 'detail'),
            'cache_misses_total',
            ['context' => 'customer', 'cache_family' => 'detail', 'source' => 'read', 'result' => 'miss'],
        ];
        yield 'cache refresh' => [
            new CacheRefreshFailedMetric('customer', 'detail', 'event'),
            'cache_refresh_failed_total',
            ['context' => 'customer', 'cache_family' => 'detail', 'source' => 'event', 'result' => 'failed'],
        ];
        yield 'retry' => [
            new RetryAttemptMetric('App\\Envelope', 'RuntimeException'),
            'retry_attempts_total',
            ['endpoint' => 'Messenger', 'operation' => 'retry'] + $message,
        ];
        yield 'dead letter' => [
            new DlqRoutingMetric('App\\Envelope', 'RuntimeException'),
            'dlq_routed_total',
            ['endpoint' => 'Messenger', 'operation' => 'dlq'] + $message,
        ];
        yield 'subscriber failure' => [
            new EventSubscriberFailureMetric('App\\Subscriber', 'App\\Event'),
            'event_subscriber_failures_total',
            [
                'endpoint' => 'EventBus',
                'operation' => 'subscribe',
                'subscriber' => 'Subscriber',
                'event_type' => 'Event',
            ],
        ];
        yield 'dispatch failure' => [
            new MessagingDispatchFailureMetric('App\\Event'),
            'messaging_dispatch_failures_total',
            ['endpoint' => 'EventBus', 'operation' => 'dispatch', 'event_type' => 'Event'],
        ];
    }
}
