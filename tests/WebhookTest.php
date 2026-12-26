<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Shiplico\Shopware\Message\RefreshDeliveryModes;
use Shiplico\Shopware\Message\ShipOrder;
use Shiplico\Shopware\MessageHandler\ShipOrderHandler;
use Shiplico\Shopware\Order\OrderReader;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Test\TestCaseBase\KernelLifecycleManager;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\SystemConfig\SystemConfigService;

final class WebhookTest extends ShopTestCase
{
    private const NUMBER = '1Z999AA10123456784';

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(SystemConfigService::class)->set(Settings::WEBHOOK_SECRET, FakeShiplico::SECRET);
    }

    public function testReceivesALabel(): void
    {
        self::assertSame(204, $this->receive('label.created'));
        self::assertCount(1, $this->queued(ShipOrder::class));
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('otherMessages')]
    public function testIgnoresTheOtherMessages(string $type, array $changes): void
    {
        self::assertSame(204, $this->receive($type, $changes));
        self::assertCount(0, $this->queued(ShipOrder::class));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function otherMessages(): iterable
    {
        yield 'specimen' => ['label.created', ['simulated' => true]];
        yield 'return' => ['return.created', ['isReturn' => true]];
        yield 'test' => ['ping', []];
    }

    public function testReadsTheDeliveryModesAgain(): void
    {
        self::assertSame(204, $this->receive('delivery_modes.updated'));
        self::assertCount(1, $this->queued(RefreshDeliveryModes::class));
    }

    public function testRefusesAWrongSignature(): void
    {
        self::assertSame(401, $this->receive('label.created', secret: 'whsec_d3Jvbmc='));
        self::assertCount(0, $this->queued(ShipOrder::class));
    }

    public function testShipsTheOrderOnce(): void
    {
        $id = $this->createOrder();
        $this->ship($id, '10007');
        $this->ship($id, '10007', 'SECOND');

        self::assertSame('shipped', $this->delivery()->getStateMachineState()?->getTechnicalName());
        self::assertSame([self::NUMBER], $this->delivery()->getTrackingCodes());
    }

    public function testDoesNotShipTheOrderOfAnotherShop(): void
    {
        $this->ship($this->createOrder(), 'OTHER');

        self::assertSame([], $this->delivery()->getTrackingCodes());
    }

    private function ship(string $id, string $orderNumber, string $trackingNumber = self::NUMBER): void
    {
        (new ShipOrderHandler(
            new OrderReader(self::getContainer()->get('order.repository')),
            self::getContainer()->get('order_delivery.repository'),
            self::getContainer()->get(StateMachineRegistry::class),
        ))(new ShipOrder($id, $orderNumber, $trackingNumber));
    }

    private function delivery(): OrderDeliveryEntity
    {
        $criteria = (new Criteria([$this->ids->get('delivery')]))->addAssociation('stateMachineState');
        $delivery = self::getContainer()->get('order_delivery.repository')->search($criteria, $this->context)->first();
        self::assertInstanceOf(OrderDeliveryEntity::class, $delivery);

        return $delivery;
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function receive(string $type, array $changes = [], string $secret = FakeShiplico::SECRET): int
    {
        $body = json_encode(['type' => $type, 'timestamp' => date(\DATE_ATOM), 'data' => $changes + [
            'order' => ['id' => '7', 'reference' => '10007'],
            'trackingNumber' => self::NUMBER,
            'isReturn' => false,
            'simulated' => false,
        ]], \JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = base64_encode(hash_hmac('sha256', "msg_1.$timestamp.$body", (string) base64_decode(substr($secret, 6), true), true));

        $browser = KernelLifecycleManager::createBrowser(KernelLifecycleManager::getKernel());
        $browser->request('POST', '/api/_action/shiplico/webhook', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WEBHOOK_ID' => 'msg_1',
            'HTTP_WEBHOOK_TIMESTAMP' => (string) $timestamp,
            'HTTP_WEBHOOK_SIGNATURE' => "v1,$signature",
        ], content: $body);

        return $browser->getResponse()->getStatusCode();
    }
}
