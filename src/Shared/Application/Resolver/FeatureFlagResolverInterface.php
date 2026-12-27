<?php

declare(strict_types=1);

namespace App\Shared\Application\Resolver;

/**
 * Tells whether a feature flag is on (docs/feature-flags.md).
 */
interface FeatureFlagResolverInterface
{
    /**
     * It never throws. Whatever goes wrong, the flag is off.
     *
     * @param string $flag the name in deploy/flags, for example `core-service.new-search`
     * @param string $userId the UUID of the user, never an email address, because its plain hash
     *                       leaves this service; the same user always gets the same answer
     */
    public function isEnabled(string $flag, string $userId): bool;
}
