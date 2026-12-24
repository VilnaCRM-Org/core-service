<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Exception;

use RuntimeException;

/**
 * The type or status of a customer was deleted while the customer was saved.
 */
final class CustomerReferenceNotFoundException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The type or status of the customer no longer exists.');
    }
}
