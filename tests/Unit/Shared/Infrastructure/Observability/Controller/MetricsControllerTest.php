<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Controller;

use App\Shared\Infrastructure\Observability\Collection\PrometheusSampleCollection;
use App\Shared\Infrastructure\Observability\Controller\MetricsController;
use App\Shared\Infrastructure\Observability\Formatter\PrometheusTextFormatter;
use App\Shared\Infrastructure\Observability\Storage\PrometheusStorageInterface;
use App\Shared\Infrastructure\Observability\ValueObject\PrometheusSample;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class MetricsControllerTest extends UnitTestCase
{
    private MetricsController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $storage = $this->createMock(PrometheusStorageInterface::class);
        $storage->method('samples')->willReturn(
            new PrometheusSampleCollection(new PrometheusSample('up', 'gauge', [], 1))
        );
        $this->controller = new MetricsController($storage, new PrometheusTextFormatter());
    }

    public function testServesTheSamplesOnTheManagementPort(): void
    {
        $response = ($this->controller)(new Request(server: ['APP_METRICS_LISTENER' => '1']));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame("# TYPE up gauge\nup 1\n", $response->getContent());
        self::assertSame(
            'text/plain; version=0.0.4; charset=utf-8',
            $response->headers->get('Content-Type')
        );
    }

    public function testAHeaderOfAClientDoesNotOpenIt(): void
    {
        $this->expectException(NotFoundHttpException::class);

        ($this->controller)(new Request(server: [
            'HTTP_APP_METRICS_LISTENER' => '1',
            'APP_METRICS_LISTENER' => '0',
        ]));
    }
}
