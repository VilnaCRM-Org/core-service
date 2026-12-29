<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability\Formatter;

use App\Shared\Infrastructure\Observability\Formatter\LogRedactor;
use App\Tests\Unit\UnitTestCase;

final class LogRedactorTest extends UnitTestCase
{
    public function testTakesPersonalDataAndSecretsOutOfATextAndKeepsTheRest(): void
    {
        $redactor = new LogRedactor();

        foreach ([...$this->secrets(), ...$this->personalData(), ...$this->addresses(), ...$this->harmlessTexts()] as [$text, $expected]) {
            self::assertSame($expected, $redactor->redact($text, 1000), $text);
        }
    }

    public function testCutsALongTextAfterTheRedaction(): void
    {
        $redactor = new LogRedactor();

        self::assertSame('Bearer RE', $redactor->redact('Bearer abc.def', 9));
        self::assertSame('äö', $redactor->redact('äöü', 2));
        self::assertSame('abc', $redactor->redact('abc', 3));
    }

    public function testKnowsTheKeysWithSensitiveValues(): void
    {
        $redactor = new LogRedactor();

        foreach ([
            'password', 'client_secret', 'access_token', 'accessToken', 'Authorization', 'cookie', 'api_key',
            'email', 'mail', 'phone', 'initials', 'username', 'body', 'content',
            'email_address', 'emailAddress', 'phoneNumber', 'password_hash', 'jwt', 'credentials',
            'headers', 'cookies', 'secret_key', 'payload', 'name', 'first_name', 'lastName',
        ] as $key) {
            self::assertTrue($redactor->isSensitive($key), $key);
        }
        foreach (['event_name', 'token_class', 'flag', 'subscriber', 'reason', 'count', '0'] as $key) {
            self::assertFalse($redactor->isSensitive($key), $key);
        }
    }

    /**
     * @return iterable<array{string, string}>
     */
    private function secrets(): iterable
    {
        yield ['Authorization: Bearer abc.def-ghi, x', 'Authorization: Bearer REDACTED, x'];
        yield ['basic dXNlcjpwYXNz', 'basic REDACTED'];
        yield ['got eyJhbGciOi.eyJzdWIi.c2ln here', 'got REDACTED here'];
        yield ['got eyJhbGciOi.eyJzdWIi here', 'got REDACTED here'];
        yield ['password=hunter2;host=db', 'password=REDACTED;host=db'];
        yield ['{"client_secret": "a b c", "id": 1}', '{"client_secret": REDACTED, "id": 1}'];
        yield ["API-KEY apikey: 'x y' z", 'API-KEY apikey: REDACTED z'];
        yield ['secret_key=abc; credentials: x', 'secret_key=REDACTED; credentials: REDACTED'];
        yield ['{"password":"a\\"b c","id":1}', '{"password":REDACTED,"id":1}'];
        yield ["password='a\\'b c' d", 'password=REDACTED d'];
        yield ["Cookie: PHPSESSID=abc; a=b\nnext", "Cookie: REDACTED\nnext"];
        yield ["Digest username=\"jane\", uri=\"/x\"\nnext", "Digest REDACTED\nnext"];
        yield ['rediss://core:pa55@cache:6380/0', 'rediss://core:REDACTED'];
    }

    /**
     * @return iterable<array{string, string}>
     */
    private function personalData(): iterable
    {
        yield ['GET http://h/api?email=j%40x.io&a=1 done', 'GET http://h/api?REDACTED done'];
        yield ['No route for "GET /x" (from "https://crm.test/jane")', 'No route for "GET /x"'];
        yield ['Key (email)=(jane@example.com) exists', 'Key (email)=(REDACTED) exists'];
        yield ["<a@x.io>, 'b@x.io'", "<REDACTED>, 'REDACTED'"];
        yield ['call +380 50 123-45-67 now', 'call REDACTED now'];
        yield ['call +15551234567.', 'call REDACTED.'];
        yield ['call 0501234567, 380501234567', 'call REDACTED, REDACTED'];
        yield ['GET /api/customers/050123456', 'GET /api/customers/REDACTED'];
        yield ['uri=/api/customers/a%20jane%40example.com "x"', 'uri=REDACTED "x"'];
    }

    /**
     * @return iterable<array{string, string}>
     */
    private function addresses(): iterable
    {
        yield ['from 203.0.113.77 refused', 'from 203.0.x.x refused'];
        yield ['connect to 10.42.0.17:5432.', 'connect to 10.42.x.x:5432.'];
        yield ['from 203.0.113.77.', 'from 203.0.x.x.'];
        yield ['peer 2001:db8:85a3:0:0:8a2e:370:7334 left', 'peer 2001:db8:x left'];
        yield ['peer [2001:DB8:85a3::7334]:443', 'peer [2001:DB8:x]:443'];
        yield ['peer fe80::1ff:fe23', 'peer fe80:x'];
        yield ['peer 2001:db8:1:2:3:4:5:6: timeout', 'peer 2001:db8:x: timeout'];
        yield ['peer 2001:db8::6: timeout', 'peer 2001:db8:x: timeout'];
    }

    /**
     * @return iterable<array{string, string}>
     */
    private function harmlessTexts(): iterable
    {
        foreach ([
            'Is it ready? "yes" at 10:30:12',
            'App\Shared\Kernel::boot() took 12 ms',
            'version 1.2.3.4.5',
            'Malformed token.',
            'SQLSTATE[23505] at /srv/app/src/A.php:12',
            '01JKX8XGHV0000000000000000',
            'GET /api/customers/01JKX8XGHV0000000000000000',
            'GET /a%20b',
            'took 0.123456789 s and 12345678 bytes',
            '2026-12-29T13:47:30.677+00:00',
        ] as $text) {
            yield [$text, $text];
        }
    }
}
