<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Shiplico\Shopware\Event\OrderDescribed;
use Shiplico\Shopware\Message\SendOrder;
use Shiplico\Shopware\MessageHandler\SendOrderHandler;
use Shiplico\Shopware\Order\OrderDescriber;
use Shiplico\Shopware\Order\OrderReader;
use Shiplico\Shopware\Settings\ClientFactory;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

final class OrderTest extends ShopTestCase
{
    private FakeShiplico $shiplico;

    private EventDispatcher $dispatcher;

    private Settings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shiplico = new FakeShiplico();
        $this->dispatcher = new EventDispatcher();
        $settings = $this->createStub(SystemConfigService::class);
        $settings->method('getString')->willReturn('test-key');
        $this->settings = new Settings($settings);
    }

    public function testAPaidOrderGoesToTheQueue(): void
    {
        $this->createOrder(payment: 'open');
        self::assertCount(0, $this->queued(SendOrder::class));

        self::getContainer()->get(StateMachineRegistry::class)->transition(new Transition('order_transaction', $this->ids->get('payment'), 'paid', 'stateId'), $this->context);

        self::assertCount(1, $this->queued(SendOrder::class));
    }

    public function testAnOrderThatTheMerchantCorrectsGoesToTheQueue(): void
    {
        $this->createOrder();
        self::getContainer()->get('order_address.repository')->update([['id' => $this->ids->get('address'), 'city' => 'Dallas']], $this->context);

        self::assertCount(1, $this->queued(SendOrder::class));
    }

    public function testSendsTheOrder(): void
    {
        $id = $this->createOrder([0.8, 0.25]);
        $this->send($id);

        $call = $this->shiplico->calls[0];
        $articles = array_map(static fn (array $article): array => array_diff_key($article, ['reference' => 0]), $call['body']['articles']);
        self::assertEqualsCanonicalizing([['name' => 'Product', 'quantity' => 2, 'unitPrice' => 500, 'weight' => 800], ['name' => 'Product', 'quantity' => 2, 'unitPrice' => 500, 'weight' => 250]], $articles);
        self::assertSame(['EUR', 1000], [$call['body']['currency'], $call['body']['shippingPrice']]);
        unset($call['body']['deliveryMode'], $call['body']['articles'], $call['body']['currency'], $call['body']['shippingPrice']);
        self::assertSame([
            'method' => 'PUT',
            'path' => '/orders/' . $id,
            'body' => [
                'reference' => '10007',
                'weight' => '2.1',
                'weightUnit' => 'kg',
                'placedAt' => '2026-12-25T10:00:00+00:00',
                'recipient' => [
                    'name' => 'Alix Example',
                    'line1' => '1 Test Street',
                    'line2' => 'Door 2',
                    'postalCode' => '78701',
                    'city' => 'Austin',
                    'state' => 'TX',
                    'country' => 'US',
                    'phone' => '+15125550100',
                    'email' => 'some@mail.de',
                ],
            ],
        ], $call);
        self::assertNotSame('', $this->shiplico->calls[0]['body']['deliveryMode']);
    }

    public function testNeverInventsAWeight(): void
    {
        $this->send($this->createOrder([0.8, null]));

        self::assertArrayNotHasKey('weight', $this->shiplico->calls[0]['body']);
        self::assertArrayNotHasKey('weightUnit', $this->shiplico->calls[0]['body']);
    }

    public function testAnotherPluginCanAddAPickupPoint(): void
    {
        $this->dispatcher->addListener(OrderDescribed::class, static function (OrderDescribed $event): void {
            $event->data['pickupPoint'] = '012345';
        });
        $this->send($this->createOrder());

        self::assertSame('012345', $this->shiplico->calls[0]['body']['pickupPoint']);
    }

    public function testDoesNotSendAnOrderThatIsNotPaid(): void
    {
        $this->send($this->createOrder(payment: 'open'));

        self::assertSame([], $this->shiplico->calls);
    }

    public function testAcceptsThatTheOrderAlreadyHasALabel(): void
    {
        $this->shiplico->statuses = [409];
        $this->send($this->createOrder());

        self::assertCount(1, $this->shiplico->calls);
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('refusals')]
    public function testTriesAgainOnlyWhenItCanHelp(int $status, string $exception): void
    {
        $this->shiplico->statuses = [$status, $status, $status];

        $this->expectException($exception);
        $this->send($this->createOrder());
    }

    /**
     * @return iterable<string, array{int, class-string<\Throwable>}>
     */
    public static function refusals(): iterable
    {
        yield 'field refused' => [422, UnrecoverableMessageHandlingException::class];
        yield 'server down' => [503, RecoverableMessageHandlingException::class];
    }

    private function send(string $id): void
    {
        (new SendOrderHandler(
            new OrderReader(self::getContainer()->get('order.repository')),
            new OrderDescriber($this->dispatcher),
            $this->settings,
            new ClientFactory($this->shiplico),
        ))(new SendOrder($id));
    }
}
