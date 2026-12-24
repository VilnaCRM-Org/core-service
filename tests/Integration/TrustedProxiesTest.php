<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Component\HttpFoundation\Request;

/**
 * The forwarded headers count only when the gateway, a private address, sends them.
 */
final class TrustedProxiesTest extends BaseApiCase
{
    public function testForwardedHeaders(): void
    {
        foreach ($this->senders() as $sender => [$address, $clientIp, $secure]) {
            $request = Request::create('http://core-service/api/health', server: [
                'REMOTE_ADDR' => $address,
                'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'evil.example',
            ]);

            self::bootKernel()->handle($request);

            self::assertSame($clientIp, $request->getClientIp(), $sender);
            self::assertSame($secure, $request->isSecure(), $sender);
            self::assertSame('core-service', $request->getHost(), $sender);
        }
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    private function senders(): iterable
    {
        yield 'gateway' => ['10.42.0.9', '203.0.113.7', true];
        yield 'public address' => ['198.51.100.4', '198.51.100.4', false];
    }
}
