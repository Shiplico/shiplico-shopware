<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Order;

use Shiplico\Exception\ApiConnectionException;
use Shiplico\Exception\ApiErrorException;
use Shiplico\Exception\ConflictException;
use Shiplico\PickupPoint;
use Shiplico\Shopware\Message\SendOrder;
use Shiplico\Shopware\Settings\ClientFactory;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Finds the points near a buyer and saves the choice.
 */
final readonly class PickupPoints
{
    /**
     * The custom field of the order that keeps the choice.
     */
    public const FIELD = 'shiplico_pickup_point';

    /**
     * What the API accepts, in grams.
     */
    private const MAX_WEIGHT = 999_999;

    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        private OrderReader $orders,
        private OrderDescriber $describer,
        private Settings $settings,
        private ClientFactory $clients,
        private EntityRepository $orderRepository,
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * Tells whether the parcel can still go to another point.
     */
    public function canChange(OrderEntity $order, Context $context): bool
    {
        $delivery = $this->orders->waitingDelivery($order);
        if ($delivery === null || $this->settings->apiKey($order->getSalesChannelId()) === '') {
            return false;
        }

        // Another plugin can have its own points.
        return self::choice($order) !== null || !isset($this->describer->describe($order, $delivery, $context)['pickupPoint']);
    }

    /**
     * @return array{point: string, network: string, label: string}|null
     */
    public static function choice(OrderEntity $order): ?array
    {
        $choice = $order->getCustomFieldsValue(self::FIELD);
        if (!\is_array($choice) || !\is_string($choice['point'] ?? null) || !\is_string($choice['network'] ?? null) || !\is_string($choice['label'] ?? null)) {
            return null;
        }

        return ['point' => $choice['point'], 'network' => $choice['network'], 'label' => $choice['label']];
    }

    /**
     * @return list<PickupPoint>
     *
     * @throws ApiConnectionException|ApiErrorException
     */
    public function near(OrderEntity $order, string $postalCode, Context $context): array
    {
        $delivery = $this->orders->waitingDelivery($order);
        $data = $delivery === null ? [] : $this->describer->describe($order, $delivery, $context);
        $recipient = $data['recipient'] ?? [];
        if ($postalCode === '' || !isset($recipient['country']) || ($data['deliveryMode'] ?? '') === '') {
            return [];
        }

        return $this->clients->create($this->settings->apiKey($order->getSalesChannelId()))->pickupPoints->list(array_filter([
            'deliveryMode' => $data['deliveryMode'],
            'country' => $recipient['country'],
            'postalCode' => $postalCode,
            // The city belongs to the postal code of the order only.
            'city' => $postalCode === ($recipient['postalCode'] ?? null) ? $recipient['city'] ?? null : null,
            'weight' => isset($data['weight']) ? min(self::MAX_WEIGHT, (int) ceil((float) $data['weight'] * 1000)) : null,
        ], static fn (int|string|null $value): bool => $value !== null));
    }

    /**
     * Saves the point, then sends it to Shiplico if the order is paid.
     *
     * @return string|null the name and the address of the point, or nothing when the parcel is already in a batch or has a label
     */
    public function choose(OrderEntity $order, PickupPoint $point, Context $context): ?string
    {
        $previous = self::choice($order);
        $choice = ['point' => $point->id, 'network' => $point->network, 'label' => $point->name . ', ' . self::address($point)];
        $this->save($order, $choice, $context);

        $delivery = $this->orders->waitingDelivery($order);
        // An order without a payment leaves later, with its point.
        if ($delivery === null || !$this->orders->isPaid($order)) {
            return $choice['label'];
        }

        try {
            $this->clients->create($this->settings->apiKey($order->getSalesChannelId()))->orders->send($order->getId(), $this->describer->describe($order, $delivery, $context));
        } catch (ConflictException) {
            // The parcel goes to the previous point.
            $this->save($order, $previous, $context);

            return null;
        } catch (ApiConnectionException|ApiErrorException) {
            $this->bus->dispatch(new SendOrder($order->getId()));
        }

        return $choice['label'];
    }

    public static function address(PickupPoint $point): string
    {
        return \sprintf('%s, %s %s', $point->address, $point->postalCode, $point->city);
    }

    /**
     * @param array{point: string, network: string, label: string}|null $choice
     */
    private function save(OrderEntity $order, ?array $choice, Context $context): void
    {
        $this->orderRepository->update([['id' => $order->getId(), 'customFields' => [self::FIELD => $choice]]], $context);
        $order->changeCustomFields([self::FIELD => $choice]);
    }
}
