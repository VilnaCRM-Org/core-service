<?php

declare(strict_types=1);

namespace App\Shared\Application\Exception;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class InvalidUlidFilterException extends BadRequestHttpException
{
    public function __construct()
    {
        parent::__construct(
            'The "ulid" filter needs an operator (lt, lte, gt, gte or between) and a valid ULID.'
        );
    }
}
