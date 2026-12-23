<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Factory;

use App\Shared\Domain\ValueObject\TenantId;

final class TenantIdFactory
{
    public function create(string $tenantId): TenantId
    {
        return new TenantId($tenantId);
    }
}
