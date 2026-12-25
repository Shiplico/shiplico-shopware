<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Subscriber;

use Shiplico\Shopware\Message\SendOrder;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressCollection;
use Shopware\Core\Checkout\Order\Event\OrderStateMachineStateChangeEvent;
use Shopware\Core\Checkout\Order\OrderEvents;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\EntityWriteResult;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class OrderSubscriber
{
    /**
     * @param EntityRepository<OrderAddressCollection> $orderAddressRepository
     */
    public function __construct(
        private MessageBusInterface $bus,
        private EntityRepository $orderAddressRepository,
    ) {
    }

    #[AsEventListener('state_enter.order_transaction.state.paid')]
    public function onPayment(OrderStateMachineStateChangeEvent $event): void
    {
        $this->bus->dispatch(new SendOrder($event->getOrderId()));
    }

    /**
     * The merchant corrected the address in the administration.
     */
    #[AsEventListener(OrderEvents::ORDER_ADDRESS_WRITTEN_EVENT)]
    public function onAddressUpdate(EntityWrittenEvent $event): void
    {
        // The administration writes a draft of the order first.
        if ($event->getContext()->getVersionId() !== Defaults::LIVE_VERSION) {
            return;
        }

        $ids = [];
        foreach ($event->getWriteResults() as $result) {
            if ($result->getOperation() === EntityWriteResult::OPERATION_UPDATE) {
                $ids[] = $result->getPrimaryKey();
            }
        }
        if ($ids === []) {
            return;
        }

        $orderIds = [];
        foreach ($this->orderAddressRepository->search(new Criteria($ids), $event->getContext())->getEntities() as $address) {
            $orderIds[$address->getOrderId()] = true;
        }
        foreach (array_keys($orderIds) as $orderId) {
            $this->bus->dispatch(new SendOrder((string) $orderId));
        }
    }
}
