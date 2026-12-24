<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Domain\ValueObject\TenantId;

/**
 * The tenant that .env.test configures as CORE_DEFAULT_TENANT_ID.
 */
final readonly class TestTenant
{
    public const string ID = '01JKX8XGHV0000000000000000';

    public function id(): TenantId
    {
        return new TenantId(self::ID);
    }
}
