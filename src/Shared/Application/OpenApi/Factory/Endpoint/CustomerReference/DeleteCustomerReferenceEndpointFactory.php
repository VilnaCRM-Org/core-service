<?php

declare(strict_types=1);

namespace App\Shared\Application\OpenApi\Factory\Endpoint\CustomerReference;

use ApiPlatform\OpenApi\OpenApi;
use App\Shared\Application\OpenApi\Factory\Endpoint\EndpointFactory;
use App\Shared\Application\OpenApi\Factory\Response\ConflictResponseFactory;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Documents that a type or a status in use cannot be deleted.
 */
final class DeleteCustomerReferenceEndpointFactory extends EndpointFactory
{
    private const ENDPOINT_URIS = [
        '/api/customer_types/{ulid}',
        '/api/customer_statuses/{ulid}',
    ];

    public function __construct(
        private readonly ConflictResponseFactory $conflictResponseFactory
    ) {
    }

    public function createEndpoint(OpenApi $openApi): void
    {
        foreach (self::ENDPOINT_URIS as $endpointUri) {
            $this->applyOperation($openApi, $endpointUri, 'Delete', [], [
                HttpResponse::HTTP_CONFLICT => $this->conflictResponseFactory->getResponse(),
            ]);
        }
    }
}
