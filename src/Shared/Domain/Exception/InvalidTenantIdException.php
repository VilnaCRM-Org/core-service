<?php

declare(strict_types=1);

namespace App\Shared\Domain\Exception;

use InvalidArgumentException;

final class InvalidTenantIdException extends InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct('The tenant id must be a canonical ULID.');
    }
}
