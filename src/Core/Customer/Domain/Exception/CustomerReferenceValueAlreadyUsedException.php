<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Exception;

use RuntimeException;

final class CustomerReferenceValueAlreadyUsedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Another customer type or status already uses this value.');
    }
}
