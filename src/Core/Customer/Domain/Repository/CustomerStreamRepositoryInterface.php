<?php

declare(strict_types=1);

namespace App\Core\Customer\Domain\Repository;

use App\Core\Customer\Domain\Entity\Customer;

interface CustomerStreamRepositoryInterface extends CustomerRepositoryInterface
{
    /**
     * Stream every persisted customer lazily.
     *
     * Reads one batch after the other, so bulk admin scans (e.g. the email
     * backfill command) keep memory bounded instead of materialising the
     * whole collection in an array. The customers of a finished batch are
     * detached: do not keep them for later changes. A failed save does not
     * end the stream.
     *
     * @return iterable<Customer>
     */
    public function findAllIterable(): iterable;
}
