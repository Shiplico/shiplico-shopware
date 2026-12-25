<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Order;

use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;

/**
 * Describes an order of Shopware in the format of the API of Shiplico.
 */
final readonly class OrderDescriber
{
    /**
     * @return array{reference: string, ...}
     */
    public function describe(OrderEntity $order, OrderDeliveryEntity $delivery, Context $context): array
    {
        return array_filter([
            'reference' => (string) $order->getOrderNumber(),
            'deliveryMode' => (string) $delivery->getShippingMethod()?->getTranslation('name'),
            'placedAt' => $order->getOrderDateTime()->format(\DATE_ATOM),
            'recipient' => $this->describeRecipient($order, $delivery),
        ], static fn (mixed $value): bool => $value !== null);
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
