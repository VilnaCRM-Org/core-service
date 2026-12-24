<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Resolver;

use App\Shared\Application\Observability\Metric\ValueObject\EndpointOperationMetricDimensions;
use Symfony\Component\HttpFoundation\Request;

/**
 * Resolves API endpoint dimensions from HTTP request.
 *
 * Creates pure Value Objects without service dependencies. The values come only from the
 * matched API resource or route, never from the path or the method that a client sent: each distinct
 * value is a series of its own in the metrics store (#336).
 */
final readonly class ApiEndpointMetricDimensionsResolver
{
    private const UNMATCHED = 'unmatched';

    public function dimensions(Request $request): EndpointOperationMetricDimensions
    {
        return new EndpointOperationMetricDimensions(
            endpoint: $this->endpoint($request),
            operation: $this->operation($request)
        );
    }

    private function endpoint(Request $request): string
    {
        $resourceClass = $request->attributes->getString('_api_resource_class', '');
        if ($resourceClass === '') {
            return $this->route($request);
        }

        $parts = explode('\\', $resourceClass);

        return $parts[count($parts) - 1];
    }

    private function operation(Request $request): string
    {
        $operationName = $request->attributes->getString('_api_operation_name', '');
        if ($operationName !== '') {
            return $operationName;
        }

        return $this->route($request);
    }

    private function route(Request $request): string
    {
        $route = $request->attributes->getString('_route', '');

        return $route === '' ? self::UNMATCHED : $route;
    }
}
