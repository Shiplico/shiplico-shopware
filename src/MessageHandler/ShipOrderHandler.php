<?php

declare(strict_types=1);

namespace Shiplico\Shopware\MessageHandler;

use Shiplico\Shopware\Message\ShipOrder;
use Shiplico\Shopware\Order\OrderReader;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryDefinition;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineTransition\StateMachineTransitionActions;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Writes the tracking number, then ships the order. The flows of the shop tell the buyer.
 */
#[AsMessageHandler]
final readonly class ShipOrderHandler
{
    /**
     * @param EntityRepository<OrderDeliveryCollection> $orderDeliveryRepository
     */
    public function __construct(
        private OrderReader $orders,
        private EntityRepository $orderDeliveryRepository,
        private StateMachineRegistry $stateMachine,
    ) {
    }

    public function __invoke(ShipOrder $message): void
    {
        $context = Context::createCLIContext();
        $order = $this->orders->find($message->orderId, $context);
        // The identifier alone does not prove that Shiplico speaks about this shop.
        if ($order === null || $message->orderNumber !== $order->getOrderNumber()) {
            return;
        }

        // A second message finds no waiting delivery.
        $delivery = $this->orders->waitingDelivery($order);
        if ($delivery === null) {
            return;
        }

        $this->orderDeliveryRepository->update([['id' => $delivery->getId(), 'trackingCodes' => [$message->trackingNumber]]], $context);
        $this->stateMachine->transition(new Transition(
            OrderDeliveryDefinition::ENTITY_NAME,
            $delivery->getId(),
            StateMachineTransitionActions::ACTION_SHIP,
            'stateId',
        ), $context);
    }
}
