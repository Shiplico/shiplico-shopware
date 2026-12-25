<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Order;

use Psr\EventDispatcher\EventDispatcherInterface;
use Shiplico\Shopware\Event\OrderDescribed;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;

/**
 * Describes an order of Shopware in the format of the API of Shiplico.
 */
final readonly class OrderDescriber
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    /**
     * @return array{reference: string, ...}
     */
    public function describe(OrderEntity $order, OrderDeliveryEntity $delivery, Context $context): array
    {
        $weight = $this->weigh($order);

        $event = new OrderDescribed($order, $context, array_filter([
            'reference' => (string) $order->getOrderNumber(),
            'deliveryMode' => (string) $delivery->getShippingMethod()?->getTranslation('name'),
            'weight' => $weight,
            'weightUnit' => $weight === null ? null : 'kg',
            'placedAt' => $order->getOrderDateTime()->format(\DATE_ATOM),
            'recipient' => $this->describeRecipient($order, $delivery),
        ], static fn (mixed $value): bool => $value !== null));
        $this->dispatcher->dispatch($event);

        return $event->data;
    }

    /**
     * Adds the weights of the products. One unknown weight makes the total unknown, never too low.
     */
    private function weigh(OrderEntity $order): ?string
    {
        $total = 0.0;
        foreach ($order->getLineItems() ?? [] as $item) {
            if ($item->getType() !== LineItem::PRODUCT_LINE_ITEM_TYPE || ($item->getPayload()['productType'] ?? null) === 'digital') {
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
