<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Delivery;

use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\CartProcessorInterface;
use Shopware\Core\Checkout\Cart\Delivery\DeliveryProcessor;
use Shopware\Core\Checkout\Cart\LineItem\CartDataCollection;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\TaxCalculator;
use Shopware\Core\Checkout\Shipping\Aggregate\ShippingMethodPrice\ShippingMethodPriceCollection;
use Shopware\Core\Checkout\Shipping\Aggregate\ShippingMethodPrice\ShippingMethodPriceEntity;
use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\Price;
use Shopware\Core\Framework\DataAbstractionLayer\Pricing\PriceCollection;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Replaces the prices of the shipping method before Shopware calculates the delivery, so the taxes stay the work of Shopware.
 */
// The products and the promotions come before, and the DeliveryProcessor comes at -5000.
#[AutoconfigureTag('shopware.cart.processor', ['priority' => -4990])]
final readonly class DeliveryPriceProcessor implements CartProcessorInterface
{
    public function __construct(
        private LinkedModes $modes,
        private TaxCalculator $taxes,
    ) {
    }

    public function process(CartDataCollection $data, Cart $original, Cart $toCalculate, SalesChannelContext $context, CartBehavior $behavior): void
    {
        $method = $data->get(DeliveryProcessor::buildKey($context->getShippingMethod()->getId()));
        if (!$method instanceof ShippingMethodEntity || !LinkedModes::isLinked($method)) {
            return;
        }

        $items = $toCalculate->getLineItems();
        $mode = $this->modes->find($method, $context->getSalesChannelId());
        $gross = $mode === null ? null : $this->modes->price($mode, $items, $context);

        // Without a price, Shopware blocks the method and asks for another one.
        $prices = new ShippingMethodPriceCollection();
        if ($gross !== null) {
            $net = $context->getTaxState() === CartPrice::TAX_STATE_GROSS ? $gross : $gross - $this->taxes->calculateGrossTaxes($gross, $items->getPrices()->getHighestTaxRule())->getAmount();
            $price = new ShippingMethodPriceEntity();
            $price->setId($method->getId());
            $price->setShippingMethodId($method->getId());
            $price->setCurrencyPrice(new PriceCollection([new Price($context->getCurrencyId(), $net, $gross, true)]));
            $prices->add($price);
        }
        $method->setPrices($prices);
    }
}
