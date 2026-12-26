<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Order;

use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryStates;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

final readonly class OrderReader
{
    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        private EntityRepository $orderRepository,
    ) {
    }

    public function find(string $id, Context $context): ?OrderEntity
    {
        $criteria = (new Criteria([$id]))->addAssociations([
            'currency',
            'deliveries.shippingMethod',
            'deliveries.shippingOrderAddress.country',
            'deliveries.shippingOrderAddress.countryState',
            'deliveries.stateMachineState',
            'lineItems.product',
            'orderCustomer',
            'transactions.stateMachineState',
        ]);

        // A variant takes the weight of its product.
        return $context->enableInheritance(fn (Context $context): ?OrderEntity => $this->orderRepository->search($criteria, $context)->getEntities()->first());
    }

    public function isPaid(OrderEntity $order): bool
    {
        foreach ($order->getTransactions() ?? [] as $transaction) {
            if ($transaction->getStateMachineState()?->getTechnicalName() === OrderTransactionStates::STATE_PAID) {
                return true;
            }
        }

        return false;
    }

    /**
     * Gives the delivery that waits for its parcel. Shopware can add a second delivery that only holds a discount.
     */
    public function waitingDelivery(OrderEntity $order): ?OrderDeliveryEntity
    {
        foreach ($order->getDeliveries() ?? [] as $delivery) {
            if ($delivery->getShippingCosts()->getTotalPrice() >= 0 && $delivery->getStateMachineState()?->getTechnicalName() === OrderDeliveryStates::STATE_OPEN) {
                return $delivery;
            }
        }

        return null;
    }
}
