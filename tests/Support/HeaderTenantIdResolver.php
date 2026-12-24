<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Application\Exception\TenantNotResolvedException;
use App\Shared\Application\Resolver\TenantIdResolverInterface;
use App\Shared\Domain\Exception\InvalidTenantIdException;
use App\Shared\Domain\ValueObject\TenantId;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Stands in for the trusted identity of the gateway, which has no contract yet.
 * It exists only in the test container: production must never trust a header.
 */
final readonly class HeaderTenantIdResolver implements TenantIdResolverInterface
{
    public const string HEADER = 'X-Test-Tenant';

    /**
     * @psalm-suppress PossiblyUnusedMethod The test container calls it.
     */
    public function __construct(
        private TenantIdResolverInterface $inner,
        private RequestStack $requestStack
    ) {
    }

    public function resolve(): TenantId
    {
        $tenantId = $this->requestStack->getMainRequest()?->headers->get(self::HEADER);

        if ($tenantId === null) {
            return $this->inner->resolve();
        }

        try {
            return new TenantId($tenantId);
        } catch (InvalidTenantIdException) {
            throw new TenantNotResolvedException();
        }
    }
}
