<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Delivery;

use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Checkout\Shipping\SalesChannel\AbstractShippingMethodRoute;
use Shopware\Core\Checkout\Shipping\SalesChannel\ShippingMethodRoute as ShopwareRoute;
use Shopware\Core\Checkout\Shipping\SalesChannel\ShippingMethodRouteResponse;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\Request;

/**
 * Hides the modes that do not fit the cart, and gives the price of the others to the checkout.
 */
#[AsDecorator(ShopwareRoute::class)]
final class ShippingMethodRoute extends AbstractShippingMethodRoute
{
    public const EXTENSION = 'shiplicoDelivery';

    public function __construct(
        #[AutowireDecorated]
        private readonly AbstractShippingMethodRoute $decorated,
        private readonly LinkedModes $modes,
        private readonly CartService $carts,
    ) {
    }

    public function getDecorated(): AbstractShippingMethodRoute
    {
        return $this->decorated;
    }

    public function load(Request $request, SalesChannelContext $context, Criteria $criteria): ShippingMethodRouteResponse
    {
        $response = $this->decorated->load($request, $context, $criteria);
        $methods = $response->getShippingMethods();
        $isCheckout = $request->query->getBoolean('onlyAvailable') || $request->request->getBoolean('onlyAvailable');
        if (!$isCheckout || $methods->filter(LinkedModes::isLinked(...))->count() === 0) {
            return $response;
        }

        $items = $this->carts->getCart($context->getToken(), $context)->getLineItems();
        if ($items->count() === 0) {
            return $response;
        }

        foreach ($methods->getElements() as $id => $method) {
            if (!LinkedModes::isLinked($method)) {
                continue;
            }
            $mode = $this->modes->find($method, $context->getSalesChannelId());
            $price = $mode === null ? null : $this->modes->price($mode, $items, $context);
            if ($mode === null || $price === null) {
                $methods->remove($id);
                continue;
            }
            $method->addExtension(self::EXTENSION, new ArrayStruct(['price' => $price, 'carrier' => $mode->carrierName, 'description' => $mode->description]));
        }
        $response->getObject()->assign(['elements' => $methods->getElements(), 'total' => $methods->count()]);

        return $response;
    }
}
