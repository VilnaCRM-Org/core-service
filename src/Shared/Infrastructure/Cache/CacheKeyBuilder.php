<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Cache;

use App\Shared\Infrastructure\Resolver\TenantCacheScopeResolver;

/**
 * Cache Key Builder Service
 *
 * Responsibilities:
 * - Centralized cache key generation
 * - Consistent email hashing strategy
 * - Eliminates duplication across repository and handlers
 *
 * Usage:
 * - buildCustomerKey($customerId) → "customer.{id}"
 * - buildCustomerEmailKey($email) → "customer.email.{hash}"
 *
 * With several tenants every key also holds the tenant id, and the email hash
 * depends on it, so a tenant can never read the entry of another one.
 */
final readonly class CacheKeyBuilder
{
    public function __construct(
        private ?TenantCacheScopeResolver $tenantScope = null
    ) {
    }

    /**
     * Build cache key from namespace and parts
     */
    public function build(string $namespace, string ...$parts): string
    {
        return implode('.', $this->scoped([$namespace, ...array_values($parts)]));
    }

    public function buildContextFamilyKey(
        string $context,
        string $family,
        string $identifierName,
        string $identifierValue,
        bool $caseInsensitive = true
    ): string {
        return $this->build(
            $context,
            $family,
            $identifierName,
            hash('sha256', $this->normalizeIdentifier($identifierValue, $caseInsensitive))
        );
    }

    public function buildRefreshDedupeKey(
        string $context,
        string $family,
        string $identifierName,
        string $identifierValue,
        string $source,
        bool $caseInsensitive = true
    ): string {
        return hash('sha256', implode('|', array_map('rawurlencode', $this->scoped([
            $context,
            $family,
            $identifierName,
            $this->normalizeIdentifier($identifierValue, $caseInsensitive),
            $source,
        ]))));
    }

    /**
     * Build customer cache key by ID
     */
    public function buildCustomerKey(string $customerId): string
    {
        return $this->build('customer', $customerId);
    }

    /**
     * Build customer email cache key with hash
     */
    public function buildCustomerEmailKey(string $email): string
    {
        $emailHash = $this->hashEmail($email);

        return $this->build('customer', 'email', $emailHash);
    }

    /**
     * Build cache key for customer collections (filters normalized + hashed)
     *
     * @param array<string, string|int|float|bool|array|null> $filters
     */
    public function buildCustomerCollectionKey(array $filters): string
    {
        ksort($filters);

        return $this->build(
            'customer',
            'collection',
            hash('sha256', json_encode($filters, \JSON_THROW_ON_ERROR))
        );
    }

    /**
     * Hash email consistently (lowercase + SHA256)
     *
     * Strategy:
     * - Lowercase normalization (email case-insensitive)
     * - SHA256 hashing (fixed length, secure)
     * - Prevents cache key length issues
     */
    public function hashEmail(string $email): string
    {
        $scope = $this->tenantScope?->resolve() ?? '';

        return hash('sha256', $scope . strtolower($email));
    }

    private function normalizeIdentifier(string $identifierValue, bool $caseInsensitive): string
    {
        if ($caseInsensitive) {
            return strtolower($identifierValue);
        }

        return $identifierValue;
    }

    /**
     * Puts the tenant after the namespace. A single tenant adds nothing.
     *
     * @param list<string> $parts
     *
     * @return list<string>
     */
    private function scoped(array $parts): array
    {
        $scope = $this->tenantScope?->resolve() ?? '';

        return $scope === ''
            ? $parts
            : [$parts[0], $scope, ...array_slice($parts, 1)];
    }
}
