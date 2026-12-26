<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Tests;

use Shiplico\Shopware\Settings\ClientFactory;
use Shiplico\Shopware\Settings\ConnectionException;
use Shiplico\Shopware\Settings\Settings;
use Shiplico\Shopware\Subscriber\SettingsSubscriber;
use Shopware\Core\System\SystemConfig\Event\BeforeSystemConfigMultipleChangedEvent;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\TestDefaults;

final class SettingsTest extends ShopTestCase
{
    private FakeShiplico $shiplico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shiplico = new FakeShiplico();
    }

    public function testConnectsTheShop(): void
    {
        $event = $this->save();

        self::assertSame([
            'method' => 'POST',
            'path' => '/webhook-endpoints',
            'body' => ['url' => 'https://shop.example.com/api/_action/shiplico/webhook', 'events' => ['label.created', 'delivery_modes.updated']],
        ], $this->shiplico->calls[0]);
        self::assertSame(FakeShiplico::SECRET, $event->getConfig()[Settings::WEBHOOK_SECRET]);
    }

    public function testKeepsTheAddressThatExists(): void
    {
        $this->config()->set(Settings::WEBHOOK_ID, 'known');
        $event = $this->save();

        self::assertSame(['PUT'], array_column($this->shiplico->calls, 'method'));
        self::assertArrayNotHasKey(Settings::WEBHOOK_SECRET, $event->getConfig());
    }

    public function testCreatesTheAddressAgainWhenItWasDeleted(): void
    {
        $this->config()->set(Settings::WEBHOOK_ID, 'deleted');
        $this->shiplico->statuses = [404, 201];
        $this->save();

        self::assertSame(['PUT', 'POST'], array_column($this->shiplico->calls, 'method'));
    }

    public function testASalesChannelHasItsOwnAddress(): void
    {
        $this->config()->set(Settings::WEBHOOK_ID, 'other');
        $this->save(salesChannelId: TestDefaults::SALES_CHANNEL);

        self::assertSame(['POST'], array_column($this->shiplico->calls, 'method'));
        self::assertStringEndsWith('/shiplico/webhook/' . TestDefaults::SALES_CHANNEL, $this->shiplico->calls[0]['body']['url']);
    }

    public function testOnlyChecksTheKeyWithoutEncryption(): void
    {
        $this->save(shopUrl: 'http://localhost');

        self::assertSame(['GET'], array_column($this->shiplico->calls, 'method'));
    }

    public function testExplainsAWrongKey(): void
    {
        $this->shiplico->statuses = [401];

        $this->expectException(ConnectionException::class);
        $this->expectExceptionMessage('The connection to Shiplico does not work. The API key is missing, unknown or revoked.');
        $this->save();
    }

    public function testIgnoresTheOtherSettings(): void
    {
        $this->config()->set('core.basicInformation.shopName', 'Shop');
        $this->save('');

        self::assertSame([], $this->shiplico->calls);
    }

    private function save(string $key = 'test-key', ?string $salesChannelId = null, string $shopUrl = 'https://shop.example.com'): BeforeSystemConfigMultipleChangedEvent
    {
        $event = new BeforeSystemConfigMultipleChangedEvent([Settings::API_KEY => $key], $salesChannelId);
        (new SettingsSubscriber(new ClientFactory($this->shiplico), new Settings($this->config()), self::getContainer()->get('router'), $shopUrl))($event);

        return $event;
    }

    private function config(): SystemConfigService
    {
        return self::getContainer()->get(SystemConfigService::class);
    }
}
