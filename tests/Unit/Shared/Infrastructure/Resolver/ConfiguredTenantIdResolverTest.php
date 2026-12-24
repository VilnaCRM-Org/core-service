<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Resolver;

use App\Shared\Application\Exception\TenantNotResolvedException;
use App\Shared\Domain\Exception\InvalidTenantIdException;
use App\Shared\Infrastructure\Factory\TenantIdFactory;
use App\Shared\Infrastructure\Resolver\ConfiguredTenantIdResolver;
use App\Tests\Support\TestTenant;
use App\Tests\Unit\UnitTestCase;

final class ConfiguredTenantIdResolverTest extends UnitTestCase
{
    public function testResolvesTheConfiguredTenantInSingleMode(): void
    {
        $this->assertEquals(
            (new TestTenant())->id(),
            $this->resolver('single', TestTenant::ID)->resolve()
        );
    }

    /**
     * @dataProvider otherModes
     */
    public function testEveryOtherModeHasNoTenant(string $mode): void
    {
        try {
            $this->resolver($mode, TestTenant::ID)->resolve();
            $this->fail('A tenant must not be guessed.');
        } catch (TenantNotResolvedException $exception) {
            $this->assertSame(401, $exception->getStatusCode());
            $this->assertSame(['WWW-Authenticate' => 'Bearer'], $exception->getHeaders());
            $this->assertSame('The request has no valid tenant.', $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public function otherModes(): iterable
    {
        yield 'multi' => ['multi'];
        yield 'empty' => [''];
        yield 'typing error' => ['Single'];
    }

    public function testRejectsAMalformedConfiguredTenant(): void
    {
        $this->expectException(InvalidTenantIdException::class);

        $this->resolver('single', 'not-a-tenant')->resolve();
    }

    private function resolver(string $mode, string $tenantId): ConfiguredTenantIdResolver
    {
        return new ConfiguredTenantIdResolver(new TenantIdFactory(), $mode, $tenantId);
    }
}
