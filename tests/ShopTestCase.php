<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Tests;

use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryStates;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Test\TestCaseBase\IntegrationTestBehaviour;
use Shopware\Core\Framework\Test\TestCaseBase\QueueTestBehaviour;
use Shopware\Core\Test\Integration\Builder\Order\OrderBuilder;
use Shopware\Core\Test\Stub\Framework\IdsCollection;

abstract class ShopTestCase extends TestCase
{
    use IntegrationTestBehaviour;
    use QueueTestBehaviour;

    protected IdsCollection $ids;

    protected Context $context;

    protected function setUp(): void
    {
        $this->ids = new IdsCollection();
        $this->context = Context::createCLIContext();
    }

    /**
     * @param list<float|null> $weights the weight of each product. The buyer takes two of each
     */
    protected function createOrder(array $weights = [0.8], string $payment = 'paid'): string
    {
        $price = new CalculatedPrice(10, 10, new CalculatedTaxCollection(), new TaxRuleCollection());
        $order = (new OrderBuilder($this->ids, '10007'))
            ->orderCustomer('Alix', 'customer')
            ->addTransaction('payment', ['stateId' => $this->getStateMachineState(OrderTransactionStates::STATE_MACHINE, $payment)])
            ->build();
        $order['orderDateTime'] = '2026-12-25 10:00:00.000';
        $order['deliveries'] = [[
            'id' => $this->ids->get('delivery'),
            'stateId' => $this->getStateMachineState(OrderDeliveryStates::STATE_MACHINE),
            'shippingMethodId' => $this->getValidShippingMethodId(),
            'shippingCosts' => $price,
            'shippingDateEarliest' => '2026-12-26',
            'shippingDateLatest' => '2026-12-28',
            'trackingCodes' => [],
            'shippingOrderAddress' => [
                'id' => $this->ids->get('address'),
                'firstName' => 'Alix',
                'lastName' => 'Example',
                'street' => '1 Test Street',
                'additionalAddressLine1' => 'Door 2',
                'zipcode' => '78701',
                'city' => 'Austin',
                'phoneNumber' => '+15125550100',
                'country' => ['id' => $this->ids->get('country'), 'name' => 'United States', 'iso' => 'US'],
                'countryState' => ['id' => $this->ids->get('state'), 'countryId' => $this->ids->get('country'), 'shortCode' => 'US-TX', 'name' => 'Texas'],
            ],
        ]];
        $order['billingAddress'] = ['id' => $order['billingAddressId'], 'orderId' => $order['id']] + $order['deliveries'][0]['shippingOrderAddress'];
        unset($order['addresses'], $order['orderCustomer']['customerId']);

        foreach ($weights as $i => $weight) {
            $order['lineItems'][] = [
                'id' => $this->ids->get('line-' . $i),
                'identifier' => $this->ids->get('product-' . $i),
                'productId' => $this->ids->get('product-' . $i),
                'referencedId' => $this->ids->get('product-' . $i),
                'type' => 'product',
                'label' => 'Product',
                'quantity' => 2,
                'price' => $price,
                'payload' => ['productNumber' => 'P' . $i],
                'product' => [
                    'id' => $this->ids->get('product-' . $i),
                    'productNumber' => $this->ids->get('product-' . $i),
                    'name' => 'Product',
                    'stock' => 10,
                    'weight' => $weight,
                    'price' => [['currencyId' => Defaults::CURRENCY, 'gross' => 10, 'net' => 10, 'linked' => false]],
                    'tax' => ['name' => 'tax', 'taxRate' => 0],
                ],
            ];
        }

        self::getContainer()->get('order.repository')->create([$order], $this->context);

        return $order['id'];
    }

    /**
     * @param class-string $class
     *
     * @return list<object>
     */
    protected function queued(string $class): array
    {
        $messages = [];
        foreach (self::getContainer()->get('messenger.test_receiver_locator')->get('async')->all() as $envelope) {
            if ($envelope->getMessage() instanceof $class) {
                $messages[] = $envelope->getMessage();
            }
        }

        return $messages;
    }
}
