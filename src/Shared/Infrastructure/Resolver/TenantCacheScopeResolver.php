<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Application\Resolver\TenantIdResolverInterface;

/**
 * Returns the part of a cache key that keeps the entries of two tenants apart.
 *
 * It is empty for a single tenant, so the keys stay as they always were.
 */
final readonly class TenantCacheScopeResolver
{
    private const SINGLE_TENANT_MODE = 'single';

    public function __construct(
        private TenantIdResolverInterface $tenantIdResolver,
        private string $tenancyMode
    ) {
    }

    public function resolve(): string
    {
        return $this->tenancyMode === self::SINGLE_TENANT_MODE
            ? ''
            : (string) $this->tenantIdResolver->resolve();
    }
}
