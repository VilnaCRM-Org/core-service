<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Validator;

use App\Shared\Infrastructure\Validator\StrictAccessTokenValidator;
use App\Tests\Unit\UnitTestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Throwable;
use TypeError;

final class StrictAccessTokenValidatorTest extends UnitTestCase
{
    public function testATokenWithRolesIsAccepted(): void
    {
        // This text gives a payload with both characters that base64url replaces.
        $token = $this->token('{"x":"???>>>~~~","roles":["ROLE_USER","ROLE_ADMIN"]}');
        $badge = $this->badge();

        self::assertStringContainsString('_', $token);
        self::assertStringContainsString('-', $token);
        self::assertSame($badge, $this->validator($badge)->getUserBadgeFrom($token));
    }

    public function testATokenWithoutProperRolesIsRefused(): void
    {
        $payloads = [
            '{}',
            'null',
            '"text"',
            '{"roles":null}',
            '{"roles":"ROLE_USER"}',
            '{"roles":[]}',
            '{"roles":["ROLE_USER",""]}',
            '{"roles":["ROLE_USER",["ROLE_ADMIN"]]}',
        ];

        foreach ($payloads as $payload) {
            $refusal = $this->refusalOf($this->validator($this->badge()), $this->token($payload));

            self::assertSame('The token names no roles.', $refusal?->getMessage(), $payload);
        }
    }

    public function testAnErrorInTheClaimsOfTheUserIsARefusal(): void
    {
        $badge = new UserBadge('subject', static fn () => throw new TypeError());
        $refusal = $this->refusalOf(
            $this->validator($badge),
            $this->token('{"roles":["ROLE_USER"]}')
        );

        self::assertSame('Malformed token.', $refusal?->getMessage());
    }

    public function testATokenWithoutAPayloadIsRefused(): void
    {
        $refusal = $this->refusalOf($this->validator($this->badge()), 'token');

        self::assertInstanceOf(BadCredentialsException::class, $refusal);
    }

    public function testAnErrorOfTheHandlerIsARefusal(): void
    {
        $error = new TypeError();
        $refusal = $this->refusalOf($this->failingValidator($error), 'token');

        self::assertInstanceOf(BadCredentialsException::class, $refusal);
        self::assertSame($error, $refusal->getPrevious());
        self::assertSame(0, $refusal->getCode());
        self::assertSame('Malformed token.', $refusal->getMessage());
    }

    public function testTheRefusalOfTheHandlerStays(): void
    {
        $expected = new AuthenticationException();

        self::assertSame($expected, $this->refusalOf($this->failingValidator($expected), 'token'));
    }

    public function testARefusalIsLoggedWithItsReason(): void
    {
        $error = new TypeError();
        $malformed = ['reason' => 'Malformed token.', 'exception' => $error];
        $noRoles = ['reason' => 'The token names no roles.', 'exception' => null];

        $this->refusalOf($this->failingValidator($error, $this->expectLog($malformed)), 'token');
        $this->refusalOf($this->validator($this->badge(), $this->expectLog($noRoles)), 'token');
    }

    /**
     * @param array<string, string|TypeError|null> $context
     */
    private function expectLog(array $context): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with('The token was refused', ['error_code' => 'access_token_refused'] + $context);

        return $logger;
    }

    private function refusalOf(
        StrictAccessTokenValidator $validator,
        string $token
    ): ?AuthenticationException {
        try {
            $validator->getUserBadgeFrom($token);
        } catch (AuthenticationException $refusal) {
            return $refusal;
        }

        return null;
    }

    private function validator(
        UserBadge $badge,
        ?LoggerInterface $logger = null
    ): StrictAccessTokenValidator {
        $inner = $this->createMock(AccessTokenHandlerInterface::class);
        $inner->method('getUserBadgeFrom')->willReturn($badge);

        return new StrictAccessTokenValidator(
            $inner,
            $logger ?? $this->createMock(LoggerInterface::class)
        );
    }

    private function failingValidator(
        Throwable $error,
        ?LoggerInterface $logger = null
    ): StrictAccessTokenValidator {
        $inner = $this->createMock(AccessTokenHandlerInterface::class);
        $inner->method('getUserBadgeFrom')->willThrowException($error);

        return new StrictAccessTokenValidator(
            $inner,
            $logger ?? $this->createMock(LoggerInterface::class)
        );
    }

    private function badge(): UserBadge
    {
        return new UserBadge(
            $this->faker->uuid(),
            static fn (string $identifier): InMemoryUser => new InMemoryUser($identifier, null)
        );
    }

    private function token(string $payload): string
    {
        $encoded = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');

        return 'header.' . $encoded . '.signature';
    }
}
