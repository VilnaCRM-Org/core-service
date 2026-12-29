<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * API Platform 4.4 no longer names the charset of formats such as application/ld+json. The clients
 * know the header with it, so it stays until the contract of the API changes on purpose.
 */
final readonly class JsonCharsetListener
{
    #[AsEventListener]
    public function __invoke(ResponseEvent $event): void
    {
        $headers = $event->getResponse()->headers;
        $type = $headers->get('Content-Type') ?? '';
        if (str_ends_with($type, '+json')) {
            $headers->set('Content-Type', $type . '; charset=utf-8');
        }
    }
}
