<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Repository;

use App\Core\Customer\Domain\Entity\Customer;
use DateTimeImmutable;

interface RecentCustomerRepositoryInterface
{
    /**
     * The customers that were created or changed since a time, for reading only.
     *
     * @return iterable<Customer>
     */
    public function findUpdatedSince(DateTimeImmutable $since): iterable;
}
