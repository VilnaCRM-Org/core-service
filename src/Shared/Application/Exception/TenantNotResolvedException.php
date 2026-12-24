<?php

declare(strict_types=1);

namespace App\Shared\Application\Exception;

use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

final class TenantNotResolvedException extends UnauthorizedHttpException
{
    public function __construct()
    {
        parent::__construct('Bearer', 'The request has no valid tenant.');
    }
}
