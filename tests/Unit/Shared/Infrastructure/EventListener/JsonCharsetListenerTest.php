<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\EventListener;

use App\Shared\Infrastructure\EventListener\JsonCharsetListener;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class JsonCharsetListenerTest extends UnitTestCase
{
    public function testNamesTheCharsetOfTheFormatsOfTheApi(): void
    {
        foreach ([
            'application/ld+json' => 'application/ld+json; charset=utf-8',
            'application/problem+json; charset=utf-8' => 'application/problem+json; charset=utf-8',
            'application/json' => 'application/json',
            'text/plain' => 'text/plain',
        ] as $type => $expected) {
            self::assertSame($expected, $this->answeredType(['Content-Type' => $type]));
        }
    }

    public function testAddsNoTypeToAnEmptyAnswer(): void
    {
        self::assertNull($this->answeredType([]));
    }

    /**
     * @param array<string, string> $headers
     */
    private function answeredType(array $headers): ?string
    {
        $response = new Response('', Response::HTTP_OK, $headers);
        (new JsonCharsetListener())(new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            new Request(),
            HttpKernelInterface::MAIN_REQUEST,
            $response
        ));

        return $response->headers->get('Content-Type');
    }
}
