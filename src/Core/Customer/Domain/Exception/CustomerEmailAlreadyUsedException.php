<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Exception;

use RuntimeException;

final class CustomerEmailAlreadyUsedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Another customer already uses this email address.');
    }
}
