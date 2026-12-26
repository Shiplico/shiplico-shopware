<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Delivery;

use Psr\Log\LoggerInterface;
use Shiplico\DeliveryMode;
use Shiplico\Exception\ExceptionInterface;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\Checkout\Cart\LineItem\LineItemCollection;
use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

/**
 * Finds the delivery mode of a shipping method, and its price for a cart.
 */
final readonly class LinkedModes
{
    public function __construct(
        private DeliveryModes $modes,
        private Settings $settings,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Tells whether the price of the shipping method comes from Shiplico.
     */
    public static function isLinked(ShippingMethodEntity $method): bool
    {
        return self::modeId($method) !== null;
    }

    public function find(ShippingMethodEntity $method, string $salesChannelId): ?DeliveryMode
    {
        $id = self::modeId($method);
        $apiKey = $this->settings->apiKey($salesChannelId);
        if ($id === null || $apiKey === '') {
            return null;
        }

        try {
            foreach ($this->modes->all($apiKey) as $mode) {
                if ($mode->id === $id) {
                    return $mode;
                }
            }
        } catch (ExceptionInterface $exception) {
            $this->logger->error('Shiplico does not give the delivery modes.', ['exception' => $exception]);
        }

        return null;
    }

    /**
     * Gives what the buyer pays with the taxes, or nothing when the mode does not fit the cart.
     */
    public function price(DeliveryMode $mode, LineItemCollection $items, SalesChannelContext $context): ?float
    {
        $location = $context->getShippingLocation();
        if ($mode->currency !== $context->getCurrency()->getIsoCode()) {
            return null;
        }

        $weight = 0.0;
        foreach ($items as $item) {
            $weight += ($item->getDeliveryInformation()?->getWeight() ?? 0.0) * $item->getQuantity();
        }

        $price = $mode->priceFor(
            (string) $location->getCountry()->getIso(),
            round($weight * 1000, 3),
            (int) round($items->getPrices()->getTotalPriceAmount() * 100),
            $location->getAddress()?->getZipcode(),
        );

        return $price === null ? null : $price / 100;
    }

    private static function modeId(ShippingMethodEntity $method): ?string
    {
        $id = $method->getTranslation('customFields')[DeliveryModeField::NAME] ?? null;

        return \is_string($id) && $id !== '' ? $id : null;
    }
}
