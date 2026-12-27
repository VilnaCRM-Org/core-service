<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Factory;

use App\Shared\Application\Exception\MessageInProgressException;

final readonly class MessageInProgressExceptionFactory
{
    public function create(): MessageInProgressException
    {
        return new MessageInProgressException();
    }
}
