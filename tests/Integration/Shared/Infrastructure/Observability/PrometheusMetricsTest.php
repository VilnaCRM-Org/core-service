<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Infrastructure\Observability;

use App\Core\Customer\Application\Metric\CustomersCreatedMetric;
use App\Shared\Infrastructure\Observability\Emitter\PrometheusBusinessMetricsEmitter;
use App\Shared\Infrastructure\Observability\Factory\PrometheusSampleFactory;
use App\Shared\Infrastructure\Observability\Storage\ApcuPrometheusStorage;
use App\Tests\Integration\BaseApiCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;

final class PrometheusMetricsTest extends BaseApiCase
{
    public function testAnEmittedMetricIsServedOnTheManagementPort(): void
    {
        apcu_clear_cache();
        $emitter = new PrometheusBusinessMetricsEmitter(
            new PrometheusSampleFactory(),
            new ApcuPrometheusStorage(),
            new NullLogger()
        );
        $emitter->emit(new CustomersCreatedMetric());
        $emitter->emit(new CustomersCreatedMetric());

        $response = self::$kernel->handle(
            Request::create('/metrics/app', server: ['APP_METRICS_LISTENER' => '1'])
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            <<<'TEXT'
            # TYPE customers_created_total counter
            customers_created_total{endpoint="Customer",operation="create"} 2

            TEXT,
            $response->getContent()
        );
    }

    public function testTheMetricsDoNotExistOnTheApiPort(): void
    {
        $response = self::createClient()->request('GET', '/metrics/app', [
            'headers' => ['APP_METRICS_LISTENER' => '1', 'App-Metrics-Listener' => '1'],
        ]);

        self::assertSame(404, $response->getStatusCode());
    }
}
