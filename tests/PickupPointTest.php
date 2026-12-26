<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Tests;

use PHPUnit\Framework\Attributes\TestWith;
use Shiplico\Shopware\Controller\PickupPointController;
use Shiplico\Shopware\Message\SendOrder;
use Shiplico\Shopware\Order\OrderDescriber;
use Shiplico\Shopware\Order\OrderReader;
use Shiplico\Shopware\Order\PickupPoints;
use Shiplico\Shopware\Settings\ClientFactory;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;
use Twig\Environment;

final class PickupPointTest extends ShopTestCase
{
    private const CODE = 'code-of-the-buyer-00000000000000';

    private FakeShiplico $shiplico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shiplico = new FakeShiplico();
    }

    public function testTheBuyerSeesThePointsOfTheDeliveryMode(): void
    {
        $this->createOrder();
        $answer = $this->ask('find');

        self::assertSame(['choice', '78701', null], [$answer['status'], $answer['postalCode'], $answer['chosen']]);
        self::assertSame('8 Test Street, 78701 Austin', $answer['points'][0]['address']);
        self::assertStringContainsString('country=US&postalCode=78701&city=Austin&weight=1600', $this->shiplico->calls[0]['query']);
    }

    public function testASearchElsewhereForgetsTheCityOfTheOrder(): void
    {
        $this->createOrder();

        self::assertSame('10001', $this->ask('find', ['postalCode' => '10001'])['postalCode']);
        self::assertStringNotContainsString('city=', $this->shiplico->calls[0]['query']);
    }

    public function testAHomeDeliveryShowsNothing(): void
    {
        $this->createOrder();
        $this->shiplico->statuses = [404];

        self::assertSame(['status' => 'none'], $this->ask('find'));
    }

    public function testNobodyReadsTheOrderWithoutItsCode(): void
    {
        $this->createOrder();
        $this->ask('find', code: 'another-code-000000', status: 404);
    }

    public function testTheChoiceGoesToShiplico(): void
    {
        $this->createOrder();

        self::assertSame(['chosen' => 'Corner Shop, 8 Test Street, 78701 Austin'], $this->ask('choose', ['point' => '066974']));
        self::assertSame(['066974', 'mondial_relay'], [$this->shiplico->calls[1]['body']['pickupPoint'], $this->shiplico->calls[1]['body']['pickupNetwork']]);
        self::assertNotNull($this->ask('find')['chosen']);
    }

    public function testAnUnpaidOrderKeepsTheChoiceForLater(): void
    {
        $this->createOrder(payment: 'open');
        $this->ask('choose', ['point' => '066974']);

        self::assertCount(1, $this->shiplico->calls);
        self::assertNotNull($this->ask('find')['chosen']);
    }

    /**
     * @param list<int> $statuses
     */
    #[TestWith(['000001', [], 422])]
    #[TestWith(['066974', [200, 409], 409])]
    #[TestWith(['066974', [503, 503, 503], 503])]
    public function testARefusedChoiceIsNotSaved(string $point, array $statuses, int $status): void
    {
        $this->createOrder();
        $this->shiplico->statuses = $statuses;
        $this->ask('choose', ['point' => $point], status: $status);

        self::assertNull($this->ask('find')['chosen']);
    }

    public function testTheChoiceStaysWhenShiplicoDoesNotAnswer(): void
    {
        $this->createOrder();
        $this->shiplico->statuses = [200, 503, 503, 503];
        $this->ask('choose', ['point' => '066974']);

        self::assertCount(1, $this->queued(SendOrder::class));
    }

    public function testThePageHasTheMap(): void
    {
        $page = self::getContainer()->get(Environment::class)->render('@ShiplicoShopware/storefront/component/shiplico/pickup-point.html.twig', ['order' => ['deepLinkCode' => self::CODE]]);

        self::assertStringContainsString('/shiplico/orders/' . self::CODE . '/pickup-points', $page);
        self::assertStringContainsString('bundles/shiplicoshopware/pickup-point.js', $page);
        self::assertNotNull(self::getContainer()->get(RouterInterface::class)->getRouteCollection()->get('frontend.shiplico.pickup-points.choose'));
    }

    protected function createOrder(array $weights = [0.8], string $payment = 'paid'): string
    {
        $id = parent::createOrder($weights, $payment);
        self::getContainer()->get('order.repository')->update([['id' => $id, 'deepLinkCode' => self::CODE]], $this->context);

        return $id;
    }

    /**
     * @param array<string, string> $values
     *
     * @return array<string, mixed>
     */
    private function ask(string $action, array $values = [], string $code = self::CODE, int $status = 200): array
    {
        $config = $this->createStub(SystemConfigService::class);
        $config->method('getString')->willReturn('test-key');
        $orders = self::getContainer()->get('order.repository');
        $reader = new OrderReader($orders);
        $points = new PickupPoints($reader, new OrderDescriber(new EventDispatcher()), new Settings($config), new ClientFactory($this->shiplico), $orders, self::getContainer()->get('messenger.default_bus'));
        $request = 'find' === $action ? new Request($values) : new Request(server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($values, \JSON_THROW_ON_ERROR));

        $response = (new PickupPointController($reader, $points))->{$action}($request, $code, $this->context);
        self::assertSame($status, $response->getStatusCode());

        return json_decode((string) $response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
