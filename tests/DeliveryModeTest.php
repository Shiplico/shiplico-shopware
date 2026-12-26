<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Shiplico\Shopware\Delivery\DeliveryModeField;
use Shiplico\Shopware\Delivery\DeliveryModes;
use Shiplico\Shopware\Delivery\LinkedModes;
use Shiplico\Shopware\Delivery\ShippingMethodRoute;
use Shiplico\Shopware\Order\OrderDescriber;
use Shiplico\Shopware\Order\OrderReader;
use Shiplico\Shopware\Settings\ClientFactory;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Checkout\Shipping\Cart\Error\ShippingMethodBlockedError;
use Shopware\Core\Checkout\Shipping\SalesChannel\ShippingMethodRoute as ShopwareRoute;
use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\CustomField\CustomFieldEntity;
use Shopware\Core\System\DeliveryTime\DeliveryTimeEntity;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextFactory;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextService;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\TestDefaults;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

final class DeliveryModeTest extends ShopTestCase
{
    private const ID = '01a2b37d-e983-759f-9665-cf30719afbec';

    private FakeShiplico $shiplico;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get('cache.app')->clear();
        $this->shiplico = new FakeShiplico();
    }

    #[DataProvider('carts')]
    public function testGivesThePriceOfTheCart(float $price, int $quantity, ?int $freeFrom): void
    {
        $this->offer(['freeFrom' => $freeFrom]);
        $context = $this->createCheckout();
        $cart = $this->fill($context, $quantity);

        self::assertSame($price, $cart->getShippingCosts()->getTotalPrice());
        self::assertSame(20.0 * $quantity + $price, $cart->getPrice()->getTotalPrice());
        self::assertFalse(self::isBlocked($cart));
        $method = $this->listed($context);
        self::assertNotNull($method);
        self::assertSame(['price' => $price, 'carrier' => 'UPS', 'description' => '2 working days'], $method->getExtensionOfType(ShippingMethodRoute::EXTENSION, ArrayStruct::class)?->all());
        $page = self::getContainer()->get(Environment::class)->render('@ShiplicoShopware/storefront/component/shipping/shipping-method.html.twig', ['shipping' => $method, 'context' => $context]);
        self::assertStringContainsString('UPS · 2 working days', $page);
    }

    /**
     * @return iterable<string, array{float, int, int|null}>
     */
    public static function carts(): iterable
    {
        yield 'light' => [9.9, 1, null];
        yield 'heavier' => [14.9, 2, null];
        yield 'below the free amount' => [9.9, 1, 3000];
        yield 'free' => [0.0, 2, 3000];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('otherCarts')]
    public function testHidesAModeThatDoesNotFit(int $quantity, array $changes): void
    {
        $this->offer($changes);
        $context = $this->createCheckout();

        self::assertTrue(self::isBlocked($this->fill($context, $quantity)));
        self::assertNull($this->listed($context));
    }

    /**
     * @return iterable<string, array{int, array<string, mixed>}>
     */
    public static function otherCarts(): iterable
    {
        yield 'heavy' => [9, []];
        yield 'another country' => [1, ['prices' => [['country' => 'JP', 'maxWeight' => 1000, 'amount' => 990]]]];
        yield 'another currency' => [1, ['currency' => 'USD']];
        yield 'deleted mode' => [1, ['id' => 'other']];
    }

    public function testABuyerWithoutTaxesPaysTheNetPrice(): void
    {
        $this->offer();
        $context = $this->createCheckout();
        $context->getCurrentCustomerGroup()->setDisplayGross(false);

        self::assertSame(8.32, $this->fill($context, 1)->getShippingCosts()->getTotalPrice());
    }

    public function testTheMerchantChoosesTheModeInAList(): void
    {
        $this->offer();
        $repository = self::getContainer()->get('custom_field_set.repository');
        $field = new DeliveryModeField($this->modes(), $this->settings(), $repository, self::getContainer()->get('sales_channel.repository'), new NullLogger());
        $field->update($this->context);
        $field->update($this->context);

        $criteria = (new Criteria([DeliveryModeField::id()]))->addAssociation('customFields');
        $customField = $repository->search($criteria, $this->context)->getEntities()->first()?->getCustomFields()?->first();
        self::assertInstanceOf(CustomFieldEntity::class, $customField);
        self::assertSame([['label' => ['de-DE' => 'Tracked delivery (UPS, EUR)', 'en-GB' => 'Tracked delivery (UPS, EUR)'], 'value' => self::ID]], $customField->getConfig()['options'] ?? null);
    }

    public function testTheOrderGivesTheNameOfTheMode(): void
    {
        $this->offer();
        $id = $this->createOrder();
        self::getContainer()->get('order_delivery.repository')->update([['id' => $this->ids->get('delivery'), 'shippingMethodId' => $this->createShippingMethod()]], $this->context);

        $order = (new OrderReader(self::getContainer()->get('order.repository')))->find($id, $this->context);
        self::assertNotNull($order);
        $delivery = $order->getDeliveries()?->first();
        self::assertNotNull($delivery);
        $describer = new OrderDescriber(new EventDispatcher(), new LinkedModes($this->modes(), $this->settings(), new NullLogger()));

        self::assertSame('At home', $delivery->getShippingMethod()?->getTranslation('name'));
        self::assertSame('Tracked delivery', $describer->describe($order, $delivery, $this->context)['deliveryMode']);
    }

    /**
     * Saves the key and the modes in the shop.
     *
     * @param array<string, mixed> $changes
     */
    private function offer(array $changes = []): void
    {
        // The service of the settings would call the real API.
        self::getContainer()->get('system_config.repository')->create([['configurationKey' => Settings::API_KEY, 'configurationValue' => 'test-key']], $this->context);
        $country = $this->createCheckoutContext()->getShippingLocation()->getCountry()->getIso();
        $this->shiplico->modes = [$changes + [
            'id' => self::ID,
            'name' => 'Tracked delivery',
            'description' => '2 working days',
            'carrier' => 'ups',
            'carrierName' => 'UPS',
            'service' => 'ups_standard',
            'currency' => 'EUR',
            'prices' => [
                ['country' => $country, 'maxWeight' => 1000, 'amount' => 990],
                ['country' => $country, 'maxWeight' => 5000, 'amount' => 1490],
            ],
        ]];
        $this->modes()->refresh('test-key');
    }

    private function modes(): DeliveryModes
    {
        return new DeliveryModes(new ClientFactory($this->shiplico), self::getContainer()->get('cache.app'));
    }

    private function settings(): Settings
    {
        return new Settings(self::getContainer()->get(SystemConfigService::class));
    }

    private function createShippingMethod(): string
    {
        self::getContainer()->get('shipping_method.repository')->create([[
            'id' => $this->ids->get('method'),
            'name' => 'At home',
            'technicalName' => 'shiplico_test',
            'active' => true,
            'taxType' => 'auto',
            'customFields' => [DeliveryModeField::NAME => self::ID],
            'deliveryTime' => ['id' => $this->ids->get('time'), 'name' => '2 days', 'min' => 1, 'max' => 2, 'unit' => DeliveryTimeEntity::DELIVERY_TIME_DAY],
            'prices' => [['calculation' => 1, 'quantityStart' => 1, 'currencyPrice' => [['currencyId' => Defaults::CURRENCY, 'net' => 99, 'gross' => 99, 'linked' => false]]]],
            'salesChannels' => [['id' => TestDefaults::SALES_CHANNEL]],
        ]], $this->context);

        return $this->ids->get('method');
    }

    private function createCheckout(): SalesChannelContext
    {
        return $this->createCheckoutContext([SalesChannelContextService::SHIPPING_METHOD_ID => $this->createShippingMethod()]);
    }

    /**
     * @param array<string, string> $options
     */
    private function createCheckoutContext(array $options = []): SalesChannelContext
    {
        return self::getContainer()->get(SalesChannelContextFactory::class)->create(Uuid::randomHex(), TestDefaults::SALES_CHANNEL, $options);
    }

    private function fill(SalesChannelContext $context, int $quantity): Cart
    {
        $id = $this->ids->get('product');
        self::getContainer()->get('product.repository')->create([[
            'id' => $id,
            'productNumber' => $id,
            'name' => 'Product',
            'stock' => 100,
            'weight' => 0.8,
            'price' => [['currencyId' => Defaults::CURRENCY, 'gross' => 20, 'net' => 16.81, 'linked' => true]],
            // The checkout only knows the taxes that exist before it.
            'taxId' => self::getContainer()->get('tax.repository')->searchIds((new Criteria())->addFilter(new EqualsFilter('taxRate', 19)), $this->context)->firstId(),
            'visibilities' => [['salesChannelId' => TestDefaults::SALES_CHANNEL, 'visibility' => 30]],
        ]], $this->context);

        $carts = self::getContainer()->get(CartService::class);

        return $carts->add($carts->getCart($context->getToken(), $context), new LineItem($id, LineItem::PRODUCT_LINE_ITEM_TYPE, $id, $quantity), $context);
    }

    private function listed(SalesChannelContext $context): ?ShippingMethodEntity
    {
        $response = self::getContainer()->get(ShopwareRoute::class)->load(new Request(['onlyAvailable' => true]), $context, new Criteria());

        return $response->getShippingMethods()->get($this->ids->get('method'));
    }

    private static function isBlocked(Cart $cart): bool
    {
        return $cart->getErrors()->filterInstance(ShippingMethodBlockedError::class)->count() > 0;
    }
}
