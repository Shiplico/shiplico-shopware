<?php

declare(strict_types=1);

namespace Shiplico\Shopware\MessageHandler;

use Shiplico\Exception\ApiConnectionException;
use Shiplico\Exception\ApiErrorException;
use Shiplico\Exception\ConflictException;
use Shiplico\Exception\RateLimitException;
use Shiplico\Shopware\Message\SendOrder;
use Shiplico\Shopware\Order\OrderDescriber;
use Shiplico\Shopware\Order\OrderReader;
use Shiplico\Shopware\Settings\ClientFactory;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
final readonly class SendOrderHandler
{
    /**
     * 30 minutes, in milliseconds.
     */
    private const RETRY_DELAY = 1_800_000;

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
        } catch (ApiConnectionException|ApiErrorException $exception) {
            if ($exception instanceof ApiErrorException && $exception->status < 500 && !$exception instanceof RateLimitException) {
                // The same call cannot succeed later.
                throw new UnrecoverableMessageHandlingException($exception->getMessage(), previous: $exception);
            }

            throw new RecoverableMessageHandlingException($exception->getMessage(), previous: $exception, retryDelay: self::RETRY_DELAY);
        }
    }
}
