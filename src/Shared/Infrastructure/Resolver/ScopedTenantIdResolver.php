<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\TenantId;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Returns the tenant of the current message, or else the tenant of the request.
 */
final class ScopedTenantIdResolver implements
    TenantIdResolverInterface,
    ResetInterface
{
    private ?TenantId $scopedTenantId = null;

    public function __construct(
        private readonly TenantIdResolverInterface $fallback
    ) {
    }

    public function resolve(): TenantId
    {
        return $this->scopedTenantId ?? $this->fallback->resolve();
    }

    /**
     * @return TenantId|null the tenant to enter again afterwards
     */
    public function enter(?TenantId $tenantId): ?TenantId
    {
        $previous = $this->scopedTenantId;
        $this->scopedTenantId = $tenantId;

        return $previous;
    }

    public function reset(): void
    {
        $this->scopedTenantId = null;
    }
}
