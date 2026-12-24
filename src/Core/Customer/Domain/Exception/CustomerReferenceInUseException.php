<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Exception;

use RuntimeException;

final class CustomerReferenceInUseException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(
            'The resource is still used by at least one customer.'
        );
    }
}
