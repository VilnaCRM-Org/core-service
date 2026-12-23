<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Application\Exception\TenantNotResolvedException;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\ValueObject\TenantId;
use App\Shared\Infrastructure\Factory\TenantIdFactory;

/**
 * Returns the configured tenant while the service runs for a single tenant.
 *
 * Any other mode fails closed: no source of a trusted request tenant exists
 * until the gateway contract defines one.
 */
final readonly class ConfiguredTenantIdResolver implements TenantIdResolverInterface
{
    private const SINGLE_TENANT_MODE = 'single';

    public function __construct(
        private TenantIdFactory $tenantIdFactory,
        private string $tenancyMode,
        private string $defaultTenantId
    ) {
    }

    public function resolve(): TenantId
    {
        if ($this->tenancyMode !== self::SINGLE_TENANT_MODE) {
            throw new TenantNotResolvedException();
        }

        return $this->tenantIdFactory->create($this->defaultTenantId);
    }
}
