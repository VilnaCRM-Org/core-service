<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event\Kafka;

use RdKafka\Message;
use Symfony\Component\Messenger\Stamp\NonSendableStampInterface;

/**
 * The place of a received message in its topic, to commit it later.
 */
final readonly class KafkaMessageStamp implements NonSendableStampInterface
{
    public function __construct(private Message $message)
    {
    }

    public function getMessage(): Message
    {
        return $this->message;
    }
}
