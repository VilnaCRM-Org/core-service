<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Returns the user of the request. It leaves this service in events, so anything that is not an id,
 * for example an email address, is left out.
 */
final readonly class ActorIdResolver
{
    private const UUID = '/\A[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/';

    public function __construct(private TokenStorageInterface $tokenStorage)
    {
    }

    public function resolve(): ?string
    {
        $userId = $this->tokenStorage->getToken()?->getUserIdentifier() ?? '';

        return preg_match(self::UUID, $userId) === 1 ? $userId : null;
    }
}
