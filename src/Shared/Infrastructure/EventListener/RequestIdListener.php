<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Gives every request one id. The logs and the response hold it, so an error that a client reports
 * leads to its lines. A UUID, as the gateway makes it, a ULID and 32 hex digits are kept.
 * Everything else is replaced, so that a client cannot write a name or a number into the logs.
 */
final readonly class RequestIdListener
{
    public const ATTRIBUTE = '_request_id';
    public const HEADER = 'X-Request-Id';
    private const HEADERS = [self::HEADER, 'X-Correlation-Id'];
    private const VALID = <<<'REGEX'
        /^(?:[0-9a-f]{32}|[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}
        |[0-7][0-9a-hjkmnp-tv-z]{25})$/Dxi
        REGEX;

    /** Before every other listener, so their lines have the id too. */
    #[AsEventListener(priority: 2048)]
    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $request = $event->getRequest();
            $request->attributes->set(self::ATTRIBUTE, $this->idOf($request));
        }
    }

    #[AsEventListener]
    public function onResponse(ResponseEvent $event): void
    {
        $id = $event->getRequest()->attributes->get(self::ATTRIBUTE);
        if (is_string($id)) {
            $event->getResponse()->headers->set(self::HEADER, $id);
        }
    }

    private function idOf(Request $request): string
    {
        foreach (self::HEADERS as $header) {
            $id = $request->headers->get($header) ?? '';
            if (preg_match(self::VALID, $id) === 1) {
                return $id;
            }
        }

        return bin2hex(random_bytes(16));
    }
}
