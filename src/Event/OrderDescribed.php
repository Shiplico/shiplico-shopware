<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Event;

use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;

/**
 * Lets another plugin change an order before it goes to Shiplico, for example to add a pickup point.
 */
final class OrderDescribed
{
    /**
     * @param array{reference: string, ...} $data the order in the format of the API
     */
    public function __construct(
        public readonly OrderEntity $order,
        public readonly Context $context,
        public array $data,
    ) {
    }
}
