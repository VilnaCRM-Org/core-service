<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Factory;

use Symfony\Component\HttpFoundation\JsonResponse;

final class ApiProblemJsonResponseFactory
{
    public function createNotFoundResponse(): JsonResponse
    {
        return $this->create(JsonResponse::HTTP_NOT_FOUND, 'An error occurred', 'Not Found');
    }

    public function createUnauthorizedResponse(): JsonResponse
    {
        $response = $this->create(
            JsonResponse::HTTP_UNAUTHORIZED,
            'Unauthorized',
            'Authentication credentials are missing or invalid.'
        );
        $response->headers->set('WWW-Authenticate', 'Bearer');

        return $response;
    }

    private function create(int $status, string $title, string $detail): JsonResponse
    {
        $response = new JsonResponse(
            [
                'title' => $title,
                'detail' => $detail,
                'status' => $status,
                'type' => sprintf('/errors/%d', $status),
            ],
            $status
        );
        $response->headers->set('Content-Type', 'application/problem+json; charset=utf-8');

        return $response;
    }
}
