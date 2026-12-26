<?php

declare(strict_types=1);

namespace App\Shared\Application\Bus\Event;

use App\Shared\Application\Exception\MessageInProgressException;

/**
 * Lets the effect of a message happen once, although the broker may deliver the message twice.
 */
interface IdempotentExecutorInterface
{
    /**
     * Runs the effect unless this handler has already finished this message.
     *
     * @param string $messageId a UUID
     * @param callable(): void $effect
     *
     * @throws MessageInProgressException another delivery of the message runs the effect right now
     */
    public function execute(string $messageId, string $handler, callable $effect): void;

    /**
     * Forgets every message that no topic can deliver again.
     *
     * @return int the number of forgotten messages
     */
    public function purge(): int;
}
