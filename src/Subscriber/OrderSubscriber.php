<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Subscriber;

use Shiplico\Shopware\Message\SendOrder;
use Shopware\Core\Checkout\Order\Event\OrderStateMachineStateChangeEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class OrderSubscriber
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    #[AsEventListener('state_enter.order_transaction.state.paid')]
    public function onPayment(OrderStateMachineStateChangeEvent $event): void
    {
        $this->bus->dispatch(new SendOrder($event->getOrderId()));
    }
}
