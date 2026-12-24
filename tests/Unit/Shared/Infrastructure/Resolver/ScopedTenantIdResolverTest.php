<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver;

use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Infrastructure\Resolver\ScopedTenantIdResolver;
use App\Tests\Support\TestTenant;
use App\Tests\Unit\UnitTestCase;

final class ScopedTenantIdResolverTest extends UnitTestCase
{
    public function testUsesTheEnteredTenantUntilTheReset(): void
    {
        $fallback = $this->createMock(TenantIdResolverInterface::class);
        $fallback->method('resolve')->willReturn((new TestTenant())->id());
        $entered = new TenantId((string) $this->faker->ulid());
        $resolver = new ScopedTenantIdResolver($fallback);

        $this->assertEquals((new TestTenant())->id(), $resolver->resolve());

        $resolver->enter($entered);
        $this->assertSame($entered, $resolver->resolve());

        $resolver->reset();
        $this->assertEquals((new TestTenant())->id(), $resolver->resolve());
    }
}
