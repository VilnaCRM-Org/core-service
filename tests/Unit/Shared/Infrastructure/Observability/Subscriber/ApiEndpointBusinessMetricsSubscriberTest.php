<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Subscriber;

use App\Shared\Infrastructure\Observability\Factory\MetricDimensionsFactory;
use App\Shared\Infrastructure\Observability\Resolver\ApiEndpointMetricDimensionsResolver;
use App\Shared\Infrastructure\Observability\Subscriber\ApiEndpointBusinessMetricsSubscriber;
use App\Tests\Unit\Shared\Infrastructure\Observability\BusinessMetricsEmitterSpy;
use App\Tests\Unit\UnitTestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class ApiEndpointBusinessMetricsSubscriberTest extends UnitTestCase
{
    public function testRegistersKernelResponseListenerAttribute(): void
    {
        $listener = (new ReflectionClass(ApiEndpointBusinessMetricsSubscriber::class))
            ->getAttributes(AsEventListener::class)[0]
            ->newInstance();

        self::assertSame(KernelEvents::RESPONSE, $listener->event);
        self::assertSame('onResponse', $listener->method);
    }

    public function testEmitsMetricForApiPlatformRequest(): void
    {
        $spy = new BusinessMetricsEmitterSpy();
        $subscriber = new ApiEndpointBusinessMetricsSubscriber(
            new NullLogger(),
            $spy,
            new ApiEndpointMetricDimensionsResolver(new MetricDimensionsFactory())
        );

        $request = Request::create('/api/customers', 'GET');
        $request->attributes->set('_api_resource_class', 'App\\Core\\Customer\\Domain\\Entity\\Customer');
        $request->attributes->set('_api_operation_name', '_api_/customers_get_collection');

        $event = new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new Response('', 200)
        );

        $subscriber->onResponse($event);

        self::assertSame(1, $spy->count());

        foreach ($spy->emitted() as $metric) {
            self::assertSame('EndpointInvocations', $metric->name());
            self::assertSame(1, $metric->value());
            self::assertSame('Customer', $metric->dimensions()->values()->get('Endpoint'));
            self::assertSame('_api_/customers_get_collection', $metric->dimensions()->values()->get('Operation'));
        }
    }

    public function testDoesNotEmitMetricForHealthCheckEndpoint(): void
    {
        $spy = new BusinessMetricsEmitterSpy();
        $subscriber = new ApiEndpointBusinessMetricsSubscriber(
            new NullLogger(),
            $spy,
            new ApiEndpointMetricDimensionsResolver(new MetricDimensionsFactory())
        );

        $request = Request::create('/api/health', 'GET');
        $request->attributes->set('_api_resource_class', 'App\\Internal\\HealthCheck\\Domain\\ValueObject\\HealthCheck');
        $request->attributes->set('_api_operation_name', '_api_/health_get');

        $event = new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new Response('', 204)
        );

        $subscriber->onResponse($event);

        self::assertSame(0, $spy->count());
    }

    public function testDoesNotEmitMetricForNonApiRequest(): void
    {
        $spy = new BusinessMetricsEmitterSpy();
        $subscriber = new ApiEndpointBusinessMetricsSubscriber(
            new NullLogger(),
            $spy,
            new ApiEndpointMetricDimensionsResolver(new MetricDimensionsFactory())
        );

        $request = Request::create('/favicon.ico', 'GET');

        $event = new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new Response('', 200)
        );

        $subscriber->onResponse($event);

        self::assertSame(0, $spy->count());
    }

    public function testEmitsMetricForGraphqlEndpoint(): void
    {
        $spy = new BusinessMetricsEmitterSpy();
        $subscriber = new ApiEndpointBusinessMetricsSubscriber(
            new NullLogger(),
            $spy,
            new ApiEndpointMetricDimensionsResolver(new MetricDimensionsFactory())
        );

        $request = Request::create('/api/graphql', 'POST');
        $request->attributes->set('_route', 'api_graphql_entrypoint');

        $event = new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new Response('', 200)
        );

        $subscriber->onResponse($event);

        self::assertSame(1, $spy->count());

        foreach ($spy->emitted() as $metric) {
            self::assertSame(1, $metric->value());
            self::assertSame('api_graphql_entrypoint', $metric->dimensions()->values()->get('Endpoint'));
            self::assertSame('api_graphql_entrypoint', $metric->dimensions()->values()->get('Operation'));
        }
    }

    public function testEmitsMetricWithoutOperationNameAsUnmatched(): void
    {
        $spy = new BusinessMetricsEmitterSpy();
        $subscriber = new ApiEndpointBusinessMetricsSubscriber(
            new NullLogger(),
            $spy,
            new ApiEndpointMetricDimensionsResolver(new MetricDimensionsFactory())
        );

        $request = Request::create('/api/something', 'PATCH');
        $request->attributes->set('_api_resource_class', 'App\\Core\\Customer\\Domain\\Entity\\Customer');

        $event = new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new Response('', 200)
        );

        $subscriber->onResponse($event);

        self::assertSame(1, $spy->count());

        foreach ($spy->emitted() as $metric) {
            self::assertSame(1, $metric->value());
            self::assertSame('Customer', $metric->dimensions()->values()->get('Endpoint'));
            self::assertSame('unmatched', $metric->dimensions()->values()->get('Operation'));
        }
    }

    public function testDoesNotEmitMetricOutsideApiPrefixEvenIfApiOperationAttributePresent(): void
    {
        $spy = new BusinessMetricsEmitterSpy();
        $subscriber = new ApiEndpointBusinessMetricsSubscriber(
            new NullLogger(),
            $spy,
            new ApiEndpointMetricDimensionsResolver(new MetricDimensionsFactory())
        );

        $request = Request::create('/something', 'GET');
        $request->attributes->set('_api_operation', new \stdClass());

        $event = new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new Response('', 200)
        );

        $subscriber->onResponse($event);

        self::assertSame(0, $spy->count());
    }

    public function testDoesNotEmitMetricOutsideApiPrefixEvenIfResourceClassPresent(): void
    {
        $spy = new BusinessMetricsEmitterSpy();
        $subscriber = new ApiEndpointBusinessMetricsSubscriber(
            new NullLogger(),
            $spy,
            new ApiEndpointMetricDimensionsResolver(new MetricDimensionsFactory())
        );

        $request = Request::create('/something', 'GET');
        $request->attributes->set('_api_resource_class', 'App\\Shared\\Kernel');

        $event = new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new Response('', 200)
        );

        $subscriber->onResponse($event);

        self::assertSame(0, $spy->count());
    }

    public function testDoesNotEmitMetricForSubRequest(): void
    {
        $spy = new BusinessMetricsEmitterSpy();
        $subscriber = new ApiEndpointBusinessMetricsSubscriber(
            new NullLogger(),
            $spy,
            new ApiEndpointMetricDimensionsResolver(new MetricDimensionsFactory())
        );

        $request = Request::create('/api/customers', 'GET');
        $request->attributes->set('_api_resource_class', 'App\\Core\\Customer\\Domain\\Entity\\Customer');
        $request->attributes->set('_api_operation_name', '_api_/customers_get_collection');

        $event = new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::SUB_REQUEST,
            new Response('', 200)
        );

        $subscriber->onResponse($event);

        self::assertSame(0, $spy->count());
    }

    public function testMetricEmissionErrorDoesNotBreakResponse(): void
    {
        $emitter = $this->createMock(\App\Shared\Application\Observability\Emitter\BusinessMetricsEmitterInterface::class);
        $emitter->method('emit')->willThrowException(new \RuntimeException('Metrics emission failed'));

        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects(self::once())
            ->method('error')
            ->with(
                'Event subscriber execution failed',
                self::callback(static function (array $context): bool {
                    return str_contains($context['exception']->getMessage(), 'Metrics emission failed');
                })
            );

        $subscriber = new ApiEndpointBusinessMetricsSubscriber(
            $logger,
            $emitter,
            new ApiEndpointMetricDimensionsResolver(new MetricDimensionsFactory())
        );

        $request = Request::create('/api/customers', 'GET');
        $request->attributes->set('_api_resource_class', 'App\\Core\\Customer\\Domain\\Entity\\Customer');
        $request->attributes->set('_api_operation_name', '_api_/customers_get_collection');

        $event = new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            new Response('', 200)
        );

        // Should not throw - error is caught and logged
        $subscriber->onResponse($event);
    }
}
