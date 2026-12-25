<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Message;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

/**
 * Asks to send an order to Shiplico. Sending the same order twice only updates it.
 */
final readonly class SendOrder implements AsyncMessageInterface
{
    public function __construct(
        public string $orderId,
    ) {
    }
}
