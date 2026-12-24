<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Filter;

use App\Shared\Application\Exception\TenantNotResolvedException;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\TenantId;
use App\Tests\Support\TestTenant;
use App\Tests\Unit\Shared\Infrastructure\TenantFilterTestCase;

final class TenantFilterActivatorTest extends TenantFilterTestCase
{
    public function testActivatesTheCurrentTenant(): void
    {
        $this->resolveTestTenant();

        $this->activator()->activate($this->entityManager);

        $this->assertSame(self::TENANT_UUID, $this->activeTenant());
    }

    public function testReplacesTheTenantOfThePreviousRequest(): void
    {
        $this->tenantIdResolver->method('resolve')->willReturnOnConsecutiveCalls(
            new TenantId('01JKX8XGHVDZ46MWYMZT94YER4'),
            (new TestTenant())->id()
        );

        $this->activator()->activate($this->entityManager);
        $this->activator()->activate($this->entityManager);

        $this->assertSame(self::TENANT_UUID, $this->activeTenant());
    }

    public function testForgetsThePreviousTenantWhenThereIsNoNewOne(): void
    {
        $this->tenantIdResolver->method('resolve')
            ->willThrowException(new TenantNotResolvedException());
        $previous = $this->createMock(TenantIdResolverInterface::class);
        $previous->method('resolve')->willReturn((new TestTenant())->id());
        $this->activator($previous)->activate($this->entityManager);

        try {
            $this->activator()->activate($this->entityManager);
            $this->fail('There is no tenant.');
        } catch (TenantNotResolvedException) {
            $this->assertNull($this->activeTenant());
        }
    }
}
