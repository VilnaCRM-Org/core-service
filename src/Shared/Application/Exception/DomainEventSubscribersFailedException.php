<?php

declare(strict_types=1);

namespace App\Shared\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * At least one subscriber of a domain event failed, so the message has to be delivered again.
 *
 * The message names classes only: the event itself can hold personal data.
 */
final class DomainEventSubscribersFailedException extends RuntimeException
{
    /**
     * @param bool $permanent true when no subscriber can succeed in another attempt
     */
    public function __construct(
        string $subscribers,
        private readonly bool $permanent,
        Throwable $previous
    ) {
        parent::__construct(
            sprintf('Domain event subscribers failed: %s.', $subscribers),
            previous: $previous
        );
    }

    public function isPermanent(): bool
    {
        return $this->permanent;
    }
}
