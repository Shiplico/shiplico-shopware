<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Message;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

/**
 * Asks to ship an order whose label was created in Shiplico.
 */
final readonly class ShipOrder implements AsyncMessageInterface
{
    public function __construct(
        public string $orderId,
        public string $orderNumber,
        public string $trackingNumber,
    ) {
    }
}
