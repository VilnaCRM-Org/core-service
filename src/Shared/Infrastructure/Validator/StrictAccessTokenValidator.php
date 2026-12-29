<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Validator;

use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Throwable;

/**
 * Closes two gaps of the handler of Symfony: it makes a token without roles the token of a user,
 * and a malformed token can end in a PHP error instead of a refusal.
 */
final readonly class StrictAccessTokenValidator implements AccessTokenHandlerInterface
{
    public function __construct(
        private AccessTokenHandlerInterface $inner,
        private LoggerInterface $logger
    ) {
    }

    public function getUserBadgeFrom(string $accessToken): UserBadge
    {
        try {
            $badge = $this->inner->getUserBadgeFrom($accessToken);
            // Symfony reads the claims of the user later, where an error would not be a refusal.
            $badge->getUser();
        } catch (AuthenticationException $exception) {
            throw $exception;
        } catch (Throwable $error) {
            throw $this->refusal('Malformed token.', $error);
        }

        if (! $this->namesRoles($accessToken)) {
            throw $this->refusal('The token names no roles.');
        }

        return $badge;
    }

    /**
     * Symfony logs its own refusals only.
     */
    private function refusal(string $reason, ?Throwable $error = null): BadCredentialsException
    {
        $this->logger->warning('The token was refused', [
            'error_code' => 'access_token_refused',
            'reason' => $reason,
            'exception' => $error,
        ]);

        return new BadCredentialsException($reason, 0, $error);
    }

    private function namesRoles(string $verifiedToken): bool
    {
        $payload = explode('.', $verifiedToken)[1] ?? '';
        $claims = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
        $roles = is_array($claims) ? $claims['roles'] ?? null : null;

        return is_array($roles)
            && $roles !== []
            && array_filter($roles, is_string(...)) === $roles
            && ! in_array('', $roles, true);
    }
}
