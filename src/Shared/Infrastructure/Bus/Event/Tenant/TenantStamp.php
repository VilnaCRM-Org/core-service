<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Tenant;

use Symfony\Component\Messenger\Stamp\StampInterface;

final readonly class TenantStamp implements StampInterface
{
    public function __construct(private string $tenantId)
    {
    }

    public function getTenantId(): string
    {
        return $this->tenantId;
    }
}
