<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Application\Resolver\FeatureFlagResolverInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Asks the flag relay of the platform with OFREP, the open protocol of OpenFeature.
 *
 * Without the address of a relay every flag is off, and nothing is asked. The same holds for a
 * name that no flag can have.
 */
final readonly class OfrepFeatureFlagResolver implements FeatureFlagResolverInterface
{
    /** A request waits for the answer, so a slow relay counts as no relay. */
    private const MAX_SECONDS = 0.09;

    /** The names that scripts/flags_lint.py allows. No other can leave the path of the flags. */
    private const NAME = '/\Acore-service\.[a-z0-9]+(-[a-z0-9]+)*\z/';

    public function __construct(
        private HttpClientInterface $httpClient,
        private LoggerInterface $logger,
        private string $relayUrl
    ) {
    }

    public function isEnabled(string $flag, string $userId): bool
    {
        if ($this->relayUrl === '' || preg_match(self::NAME, $flag) !== 1) {
            return false;
        }

        try {
            return $this->evaluate($flag, $userId) === true;
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('The feature flag is off, because the relay gave no answer', [
                'error_code' => 'flag_relay_unavailable',
                'flag' => $flag,
                'exception' => $exception,
            ]);

            return false;
        }
    }

    private function evaluate(string $flag, string $userId): mixed
    {
        $response = $this->httpClient->request(
            'POST',
            rtrim($this->relayUrl, '/') . '/ofrep/v1/evaluate/flags/' . $flag,
            [
                // The relay may log the key, so it never gets the id itself.
                'json' => ['context' => ['targetingKey' => hash('sha256', $userId)]],
                'timeout' => self::MAX_SECONDS,
                'max_duration' => self::MAX_SECONDS,
                'max_redirects' => 0,
                // Without it curl waits seconds for a name server that is down.
                'extra' => ['curl' => [CURLOPT_QUICK_EXIT => true]],
            ]
        );

        return $response->toArray()['value'] ?? null;
    }
}
