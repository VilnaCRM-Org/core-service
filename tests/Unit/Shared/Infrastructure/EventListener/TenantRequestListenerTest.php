<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\EventListener;

use App\Core\Customer\Domain\Entity\Customer;
use App\Internal\HealthCheck\Domain\ValueObject\HealthCheck;
use App\Shared\Application\Exception\TenantNotResolvedException;
use App\Shared\Infrastructure\EventListener\TenantRequestListener;
use App\Tests\Unit\Shared\Infrastructure\TenantFilterTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class TenantRequestListenerTest extends TenantFilterTestCase
{
    /**
     * @dataProvider businessRequests
     *
     * @param array<string, string> $attributes
     */
    public function testActivatesTheTenantOfABusinessRequest(array $attributes): void
    {
        $this->resolveTestTenant();

        $this->handle($attributes);

        $this->assertSame(self::TENANT_UUID, $this->activeTenant());
    }

    /**
     * @dataProvider businessRequests
     *
     * @param array<string, string> $attributes
     */
    public function testRefusesABusinessRequestWithoutATenant(array $attributes): void
    {
        $this->tenantIdResolver->method('resolve')
            ->willThrowException(new TenantNotResolvedException());

        $this->expectException(TenantNotResolvedException::class);

        $this->handle($attributes);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public function businessRequests(): iterable
    {
        yield 'GraphQL' => [['_route' => 'api_graphql_entrypoint']];
        yield 'REST' => [['_route' => 'x', '_api_resource_class' => Customer::class]];
    }

    /**
     * @dataProvider otherRequests
     *
     * @param array<string, string> $attributes
     */
    public function testNeedsNoTenantForOtherRequests(array $attributes): void
    {
        $this->tenantIdResolver->expects($this->never())->method('resolve');

        $this->handle($attributes);

        $this->assertNull($this->activeTenant());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public function otherRequests(): iterable
    {
        yield 'health check' => [['_api_resource_class' => HealthCheck::class]];
        yield 'documentation' => [['_route' => 'api_doc']];
        yield 'no route' => [[]];
    }

    /**
     * @param array<string, string> $attributes
     */
    private function handle(array $attributes): void
    {
        (new TenantRequestListener($this->entityManager, $this->activator()))
            ->onKernelRequest(new RequestEvent(
                $this->createMock(HttpKernelInterface::class),
                new Request(attributes: $attributes),
                HttpKernelInterface::MAIN_REQUEST
            ));
    }
}
