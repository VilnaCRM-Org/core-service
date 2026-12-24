<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Resolver;

use App\Shared\Infrastructure\Observability\Factory\MetricDimensionsFactory;
use App\Shared\Infrastructure\Observability\Resolver\ApiEndpointMetricDimensionsResolver;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\HttpFoundation\Request;

final class ApiEndpointMetricDimensionsResolverTest extends UnitTestCase
{
    private ApiEndpointMetricDimensionsResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new ApiEndpointMetricDimensionsResolver(
            new MetricDimensionsFactory()
        );
    }

    public function testDimensionsReturnsEndpointAndOperation(): void
    {
        $request = Request::create('/api/customers', 'GET');
        $request->attributes->set('_api_resource_class', 'App\\Core\\Customer\\Domain\\Entity\\Customer');
        $request->attributes->set('_api_operation_name', '_api_/customers_get_collection');

        $dimensions = $this->resolver->dimensions($request);

        self::assertSame('Customer', $dimensions->endpoint());
        self::assertSame('_api_/customers_get_collection', $dimensions->operation());
    }

    public function testEndpointExtractsClassNameFromResourceClass(): void
    {
        $request = Request::create('/api/customer-types', 'POST');
        $request->attributes->set('_api_resource_class', 'App\\Core\\Customer\\Domain\\Entity\\CustomerType');
        $request->attributes->set('_api_operation_name', '_api_/customer-types_post');

        $dimensions = $this->resolver->dimensions($request);

        self::assertSame('CustomerType', $dimensions->endpoint());
    }

    public function testUsesTheRouteWithoutAResource(): void
    {
        $request = Request::create('/api/graphql', 'POST');
        $request->attributes->set('_api_resource_class', '');
        $request->attributes->set('_api_operation_name', '');
        $request->attributes->set('_route', 'api_graphql_entrypoint');

        $dimensions = $this->resolver->dimensions($request);

        self::assertSame('api_graphql_entrypoint', $dimensions->endpoint());
        self::assertSame('api_graphql_entrypoint', $dimensions->operation());
    }

    public function testThousandUnknownPathsAndMethodsShareOneSeries(): void
    {
        $series = [];
        for ($i = 0; $i < 1000; ++$i) {
            $dimensions = $this->resolver->dimensions(
                Request::create('/api/junk' . $i . '?q=' . $i, 'METHOD' . $i)
            );
            $series[$dimensions->endpoint() . '|' . $dimensions->operation()] = true;
        }

        self::assertSame(['unmatched|unmatched' => true], $series);
    }

    public function testOperationUsesOperationNameWhenAvailable(): void
    {
        $request = Request::create('/api/customers/01JCXYZ', 'GET');
        $request->attributes->set('_api_operation_name', '_api_/customers/{ulid}_get');

        $dimensions = $this->resolver->dimensions($request);

        self::assertSame('_api_/customers/{ulid}_get', $dimensions->operation());
    }

    public function testHandlesNestedResourceClass(): void
    {
        $request = Request::create('/api/customer-statuses', 'GET');
        $request->attributes->set('_api_resource_class', 'App\\Core\\Customer\\Domain\\Entity\\CustomerStatus');
        $request->attributes->set('_api_operation_name', '_api_/customer-statuses_get_collection');

        $dimensions = $this->resolver->dimensions($request);

        self::assertSame('CustomerStatus', $dimensions->endpoint());
        self::assertSame('_api_/customer-statuses_get_collection', $dimensions->operation());
    }
}
