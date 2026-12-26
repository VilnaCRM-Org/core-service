<?php

declare(strict_types=1);

namespace App\Shared\Application\Exception;

use RuntimeException;

/**
 * Another delivery of the same message is being handled. The message has to be tried again later.
 */
final class MessageInProgressException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Another delivery of this message is in progress.');
    }
}
