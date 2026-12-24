<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability\Controller;

use App\Shared\Infrastructure\Observability\Formatter\PrometheusTextFormatter;
use App\Shared\Infrastructure\Observability\Storage\PrometheusStorageInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The business metrics, on the management port only.
 *
 * The web server sets APP_METRICS_LISTENER for that port. A client can send headers, which
 * arrive as HTTP_*, but no server variable, so the path does not exist on the API port.
 */
#[AsController]
final readonly class MetricsController
{
    public const LISTENER_VARIABLE = 'APP_METRICS_LISTENER';

    public function __construct(
        private PrometheusStorageInterface $storage,
        private PrometheusTextFormatter $formatter
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if ($request->server->get(self::LISTENER_VARIABLE) !== '1') {
            throw new NotFoundHttpException();
        }

        return new Response(
            $this->formatter->format($this->storage->samples()),
            headers: ['Content-Type' => PrometheusTextFormatter::CONTENT_TYPE]
        );
    }
}
