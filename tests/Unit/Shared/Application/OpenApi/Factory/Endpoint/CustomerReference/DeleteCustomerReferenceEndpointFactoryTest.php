<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application\OpenApi\Factory\Endpoint\CustomerReference;

use ApiPlatform\OpenApi\Model\Info;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Paths;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\OpenApi;
use App\Shared\Application\OpenApi\Factory\Endpoint\CustomerReference as Reference;
use App\Shared\Application\OpenApi\Factory\Response\ConflictResponseFactory;
use App\Tests\Unit\UnitTestCase;

final class DeleteCustomerReferenceEndpointFactoryTest extends UnitTestCase
{
    public function testAddsConflictToBothDeleteOperations(): void
    {
        $conflict = new Response('Conflict');
        $deleted = new Response('Deleted');
        $conflictResponseFactory = $this->createMock(ConflictResponseFactory::class);
        $conflictResponseFactory->method('getResponse')->willReturn($conflict);
        $paths = new Paths();
        $uris = ['/api/customer_types/{ulid}', '/api/customer_statuses/{ulid}'];
        foreach ($uris as $uri) {
            $paths->addPath($uri, new PathItem(delete: new Operation(responses: [204 => $deleted])));
        }

        (new Reference\DeleteCustomerReferenceEndpointFactory($conflictResponseFactory))
            ->createEndpoint(new OpenApi(new Info('test', '1'), [], $paths));

        foreach ($uris as $uri) {
            $this->assertSame(
                [204 => $deleted, 409 => $conflict],
                $paths->getPath($uri)->getDelete()->getResponses()
            );
        }
    }
}
