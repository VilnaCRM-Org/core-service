<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver;

use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Infrastructure\Resolver\TenantCacheScopeResolver;
use App\Tests\Support\TestTenant;
use App\Tests\Unit\UnitTestCase;

final class TenantCacheScopeResolverTest extends UnitTestCase
{
    public function testSingleModeHasNoScope(): void
    {
        $this->assertSame('', $this->resolver('single')->resolve());
    }

    public function testEveryOtherModeUsesTheTenant(): void
    {
        $this->assertSame(TestTenant::ID, $this->resolver('multi')->resolve());
    }

    private function resolver(string $mode): TenantCacheScopeResolver
    {
        $tenantIdResolver = $this->createMock(TenantIdResolverInterface::class);
        $tenantIdResolver->method('resolve')->willReturn((new TestTenant())->id());

        return new TenantCacheScopeResolver($tenantIdResolver, $mode);
    }
}
