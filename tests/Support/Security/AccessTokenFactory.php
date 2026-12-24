<?php

declare(strict_types=1);

namespace App\Tests\Support\Security;

use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\KeyManagement\JWKFactory;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\JWSBuilder;
use Jose\Component\Signature\Serializer\CompactSerializer;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

/**
 * Signs tokens as user-service does, with the key pair of the local stack (scripts/dev_token.py).
 */
final class AccessTokenFactory
{
    private const PRIVATE_KEY = __DIR__ . '/../../../.jwt/private.pem';
    private const LIFETIME_SECONDS = 14400;

    /**
     * @param array<string, array<string>|int|string|null> $claims replace the usual ones, null leaves one out
     */
    public function create(string $role, array $claims = [], ?JWK $key = null): string
    {
        $now = time();
        $payload = array_filter([
            'iss' => 'vilnacrm-user-service',
            'aud' => 'vilnacrm-api',
            'sub' => (string) Uuid::v4(),
            'sid' => (string) Uuid::v4(),
            'jti' => (string) Uuid::v4(),
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + self::LIFETIME_SECONDS,
            'roles' => [$role],
            ...$claims,
        ], static fn (array|int|string|null $claim): bool => $claim !== null);

        $token = (new JWSBuilder(new AlgorithmManager([new RS256()])))
            ->create()
            ->withPayload(json_encode($payload, JSON_THROW_ON_ERROR))
            ->addSignature($key ?? $this->localKey(), ['alg' => 'RS256', 'typ' => 'JWT'])
            ->build();

        return (new CompactSerializer())->serialize($token, 0);
    }

    private function localKey(): JWK
    {
        if (! is_file(self::PRIVATE_KEY)) {
            throw new RuntimeException('No local key pair: run `make start` first.');
        }

        return JWKFactory::createFromKeyFile(self::PRIVATE_KEY);
    }
}
