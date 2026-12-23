<?php

declare(strict_types=1);

namespace App\Shared\Application\Resolver;

use App\Shared\Application\Exception\TenantNotResolvedException;
use App\Shared\Domain\ValueObject\TenantId;

/**
 * Tells which tenant owns the work that runs now.
 *
 * The tenant never comes from a request body or a query parameter.
 */
interface TenantIdResolverInterface
{
    /**
     * @throws TenantNotResolvedException
     */
    public function resolve(): TenantId;
}
