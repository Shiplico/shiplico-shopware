<?php

declare(strict_types=1);

namespace Shiplico\Shopware\MessageHandler;

use Shiplico\Exception\ConflictException;
use Shiplico\Shopware\Message\SendOrder;
use Shiplico\Shopware\Order\OrderDescriber;
use Shiplico\Shopware\Order\OrderReader;
use Shiplico\Shopware\Settings\ClientFactory;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendOrderHandler
{
    public function __construct(
        private OrderReader $orders,
        private OrderDescriber $describer,
        private Settings $settings,
        private ClientFactory $clients,
    ) {
    }

    public function __invoke(SendOrder $message): void
    {
        $context = Context::createCLIContext();
        $order = $this->orders->find($message->orderId, $context);
        if ($order === null || !$this->orders->isPaid($order)) {
            return;
        }

        $delivery = $this->orders->waitingDelivery($order);
        $key = $this->settings->apiKey($order->getSalesChannelId());
        if ($delivery === null || $key === '') {
            return;
        }

        try {
            $this->clients->create($key)->orders->send($order->getId(), $this->describer->describe($order, $delivery, $context));
        } catch (ConflictException) {
            // The order is in a batch or has a label in Shiplico, so the change comes too late.
        }
    }
}
