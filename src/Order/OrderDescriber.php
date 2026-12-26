<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Order;

use Psr\EventDispatcher\EventDispatcherInterface;
use Shiplico\Shopware\Delivery\LinkedModes;
use Shiplico\Shopware\Event\OrderDescribed;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\Framework\Context;

/**
 * Describes an order of Shopware in the format of the API of Shiplico.
 */
final readonly class OrderDescriber
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private ?LinkedModes $modes = null,
    ) {
    }

    /**
     * @return array{reference: string, ...}
     */
    public function describe(OrderEntity $order, OrderDeliveryEntity $delivery, Context $context): array
    {
        $weight = $this->weigh($order);
        $choice = PickupPoints::choice($order);

        $event = new OrderDescribed($order, $context, array_filter([
            'reference' => (string) $order->getOrderNumber(),
            'deliveryMode' => $this->nameDelivery($delivery->getShippingMethod(), $order->getSalesChannelId()),
            'weight' => $weight,
            'weightUnit' => $weight === null ? null : 'kg',
            'placedAt' => $order->getOrderDateTime()->format(\DATE_ATOM),
            'recipient' => $this->describeRecipient($order, $delivery),
            'articles' => $this->describeArticles($order),
            'currency' => $order->getCurrency()?->getIsoCode(),
            'shippingPrice' => self::cents(self::net($delivery->getShippingCosts(), $order)),
            'pickupPoint' => $choice['point'] ?? null,
            'pickupNetwork' => $choice['network'] ?? null,
        ], static fn (mixed $value): bool => $value !== null));
        $this->dispatcher->dispatch($event);

        return $event->data;
    }

    /**
     * The merchant can give another name to the shipping method of a delivery mode, but Shiplico only knows its own.
     */
    private function nameDelivery(?ShippingMethodEntity $method, string $salesChannelId): string
    {
        $mode = $method === null ? null : $this->modes?->find($method, $salesChannelId);

        return $mode->name ?? (string) $method?->getTranslation('name');
    }

    /**
     * Describes the articles for the customs declaration, with their price after the discounts and without the taxes.
     *
     * @return list<array<string, int|string>>
     */
    private function describeArticles(OrderEntity $order): array
    {
        $goods = $discounts = 0.0;
        foreach ($order->getLineItems() ?? [] as $item) {
            if ($item->getPrice() !== null) {
                $total = self::net($item->getPrice(), $order);
                $total < 0 ? $discounts += $total : $goods += $total;
            }
        }
        $paid = $goods > 0 ? max(0, 1 + $discounts / $goods) : 1;

        $articles = [];
        foreach ($order->getLineItems() ?? [] as $item) {
            if (!self::isShipped($item)) {
                continue;
            }
            $weight = $item->getProduct()?->getWeight() ?? 0.0;
            $articles[] = array_filter([
                'name' => mb_substr($item->getLabel(), 0, 255),
                'quantity' => $item->getQuantity(),
                'unitPrice' => $item->getPrice() === null ? 0 : self::cents(self::net($item->getPrice(), $order) / $item->getQuantity() * $paid),
                'reference' => mb_substr((string) $item->getProduct()?->getProductNumber(), 0, 190) ?: null,
                'weight' => $weight > 0 ? max(1, (int) round($weight * 1000)) : null,
            ], static fn (int|string|null $value): bool => $value !== null);
        }

        return $articles;
    }

    private static function isShipped(OrderLineItemEntity $item): bool
    {
        return $item->getType() === LineItem::PRODUCT_LINE_ITEM_TYPE && ($item->getPayload()['productType'] ?? null) !== 'digital';
    }

    private static function net(CalculatedPrice $price, OrderEntity $order): float
    {
        return $price->getTotalPrice() - ($order->getTaxStatus() === CartPrice::TAX_STATE_GROSS ? $price->getCalculatedTaxes()->getAmount() : 0);
    }

    private static function cents(float $amount): int
    {
        return max(0, (int) round($amount * 100));
    }

    /**
     * Adds the weights of the products. One unknown weight makes the total unknown, never too low.
     */
    private function weigh(OrderEntity $order): ?string
    {
        $total = 0.0;
        foreach ($order->getLineItems() ?? [] as $item) {
            if (!self::isShipped($item)) {
                continue;
            }
            $weight = $item->getProduct()?->getWeight() ?? 0.0;
            if ($weight <= 0) {
                return null;
            }
            $total += $weight * $item->getQuantity();
        }

        return $total > 0 ? rtrim(rtrim(number_format($total, 6, '.', ''), '0'), '.') : null;
    }

    /**
     * @return array<string, string>
     */
    private function describeRecipient(OrderEntity $order, OrderDeliveryEntity $delivery): array
    {
        $address = $delivery->getShippingOrderAddress();
        $country = $address?->getCountry()?->getIso();
        // Shopware writes "US-NY".
        $state = \in_array($country, ['US', 'CA'], true) ? substr((string) $address->getCountryState()?->getShortCode(), 3) : null;

        return array_filter([
            'name' => trim($address?->getFirstName() . ' ' . $address?->getLastName()),
            'company' => $address?->getCompany(),
            'line1' => $address?->getStreet(),
            'line2' => $address?->getAdditionalAddressLine1(),
            'postalCode' => $address?->getZipcode(),
            'city' => $address?->getCity(),
            'state' => $state,
            'country' => $country,
            'phone' => $address?->getPhoneNumber(),
            'email' => $order->getOrderCustomer()?->getEmail(),
        ], static fn (?string $value): bool => $value !== null && trim($value) !== '');
    }
}
