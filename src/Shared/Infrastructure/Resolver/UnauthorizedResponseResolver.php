<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Infrastructure\Factory\ApiProblemJsonResponseFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * One answer for a missing and for a refused token, which does not say what is wrong with it.
 */
final readonly class UnauthorizedResponseResolver implements
    AuthenticationEntryPointInterface,
    AuthenticationFailureHandlerInterface
{
    public function __construct(private ApiProblemJsonResponseFactory $responseFactory)
    {
    }

    public function start(
        Request $request,
        ?AuthenticationException $authException = null
    ): Response {
        return $this->responseFactory->createUnauthorizedResponse();
    }

    public function onAuthenticationFailure(
        Request $request,
        AuthenticationException $exception
    ): Response {
        return $this->responseFactory->createUnauthorizedResponse();
    }
}
