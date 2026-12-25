<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Resolver;

use App\Shared\Application\Exception\DomainEventSubscribersFailedException;
use DomainException;
use InvalidArgumentException;
use JsonException;
use LogicException;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Exception\ValidationFailedException as MessengerValidationFailure;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerFailure;
use Symfony\Component\Validator\Exception\ValidationFailedException as ValidatorValidationFailure;
use Throwable;
use TypeError;
use ValueError;

/**
 * Finds the failure that no further attempt can repair.
 */
final readonly class PermanentFailureResolver
{
    private const PERMANENT_FAILURES = [
        DomainException::class,
        InvalidArgumentException::class,
        JsonException::class,
        LogicException::class,
        MessageDecodingFailedException::class,
        MessengerValidationFailure::class,
        SerializerFailure::class,
        TypeError::class,
        ValidatorValidationFailure::class,
        ValueError::class,
    ];

    /**
     * @return Throwable|null the first permanent failure of the chain
     */
    public function resolve(?Throwable $throwable): ?Throwable
    {
        while ($throwable instanceof Throwable) {
            // It sums up several subscribers, of which its chain names only one.
            if ($throwable instanceof DomainEventSubscribersFailedException) {
                return $throwable->isPermanent() ? $throwable : null;
            }

            if ($this->isPermanentFailure($throwable)) {
                return $throwable;
            }

            $throwable = $throwable->getPrevious();
        }

        return null;
    }

    private function isPermanentFailure(Throwable $throwable): bool
    {
        foreach (self::PERMANENT_FAILURES as $permanentFailure) {
            if ($throwable instanceof $permanentFailure) {
                return true;
            }
        }

        return false;
    }
}
