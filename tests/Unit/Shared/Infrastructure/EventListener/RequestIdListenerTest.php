<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\EventListener;

use App\Shared\Infrastructure\EventListener\RequestIdListener;
use App\Tests\Unit\UnitTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class RequestIdListenerTest extends UnitTestCase
{
    private const ID = '01JKX8XGHV0000000000000000';

    public function testKeepsTheIdOfTheGateway(): void
    {
        self::assertSame(self::ID, $this->answeredId(['X-Request-Id' => self::ID]));
    }

    public function testTakesTheCorrelationIdWhenThereIsNoRequestId(): void
    {
        self::assertSame(self::ID, $this->answeredId(['X-Correlation-Id' => self::ID]));
        self::assertSame(
            self::ID,
            $this->answeredId(['X-Request-Id' => self::ID, 'X-Correlation-Id' => str_repeat('b', 16)])
        );
    }

    public function testKeepsEachKindOfId(): void
    {
        foreach ([
            '019b5f0e-7c1a-7d3e-9f4a-5b6c7d8e9f00',
            '019B5F0E-7C1A-7D3E-9F4A-5B6C7D8E9F00',
            '019b5f0e7c1a7d3e9f4a5b6c7d8e9f00',
            '7zzzzzzzzzzzzzzzzzzzzzzzzz',
        ] as $id) {
            self::assertSame($id, $this->answeredId(['X-Request-Id' => $id]));
        }
    }

    public function testReplacesWhatIsNoId(): void
    {
        foreach ($this->textsThatAreNoId() as $text) {
            self::assertMatchesRegularExpression(
                '/^[0-9a-f]{32}$/D',
                $this->answeredId(['X-Request-Id' => $text]),
                $text
            );
        }
    }

    public function testEachRequestGetsAnIdOfItsOwn(): void
    {
        self::assertNotSame($this->answeredId([]), $this->answeredId([]));
    }

    public function testAPartOfARequestGetsNoIdAndNoHeader(): void
    {
        $request = new Request();
        $kernel = $this->createMock(HttpKernelInterface::class);
        $listener = new RequestIdListener();
        $response = new Response();

        $listener->onRequest(new RequestEvent($kernel, $request, HttpKernelInterface::SUB_REQUEST));
        $listener->onResponse(
            new ResponseEvent($kernel, $request, HttpKernelInterface::SUB_REQUEST, $response)
        );

        self::assertFalse($request->attributes->has(RequestIdListener::ATTRIBUTE));
        self::assertFalse($response->headers->has(RequestIdListener::HEADER));
    }

    /**
     * @return iterable<string>
     */
    private function textsThatAreNoId(): iterable
    {
        yield '';
        yield '380501234567';
        yield 'JaneSmith-0501234567';
        yield 'jane.doe@example.com';
        yield 'a' . self::ID;
        yield self::ID . 'a';
        yield '8' . substr(self::ID, 1);
        yield self::ID . "\n";
        yield str_repeat('a', 31);
        yield str_repeat('a', 33);
        yield '019b5f0e-7c1a-7d3e-9f4a5b6c7d8e9f00';
    }

    /**
     * @param array<string, string> $headers
     */
    private function answeredId(array $headers): string
    {
        $request = new Request();
        $request->headers->add($headers);
        $kernel = $this->createMock(HttpKernelInterface::class);
        $listener = new RequestIdListener();
        $response = new Response();

        $listener->onRequest(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));
        $listener->onResponse(
            new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $response)
        );

        self::assertSame(
            $request->attributes->get(RequestIdListener::ATTRIBUTE),
            $response->headers->get(RequestIdListener::HEADER)
        );

        return (string) $response->headers->get(RequestIdListener::HEADER);
    }
}
