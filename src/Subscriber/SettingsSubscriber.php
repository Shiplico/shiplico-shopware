<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Subscriber;

use Shiplico\Exception\ExceptionInterface;
use Shiplico\Exception\NotFoundException;
use Shiplico\ShiplicoClient;
use Shiplico\Shopware\Settings\ClientFactory;
use Shiplico\Shopware\Settings\ConnectionException;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\System\SystemConfig\Event\BeforeSystemConfigMultipleChangedEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Checks the key when the merchant saves it, then asks Shiplico to send the tracking numbers to this shop.
 */
#[AsEventListener]
final readonly class SettingsSubscriber
{
    private const EVENTS = ['label.created', 'delivery_modes.updated'];

    public function __construct(
        private ClientFactory $clients,
        private Settings $settings,
        private UrlGeneratorInterface $urls,
        #[Autowire('%env(APP_URL)%')]
        private string $shopUrl,
    ) {
    }

    public function __invoke(BeforeSystemConfigMultipleChangedEvent $event): void
    {
        $key = $event->getConfig()[Settings::API_KEY] ?? null;
        if (!\is_string($key) || trim($key) === '') {
            return;
        }

        try {
            $this->connect($event, $this->clients->create(trim($key)));
        } catch (ExceptionInterface $exception) {
            throw ConnectionException::because($exception);
        }
    }

    private function connect(BeforeSystemConfigMultipleChangedEvent $event, ShiplicoClient $shiplico): void
    {
        // Shiplico refuses an address without encryption, such as the one of a shop in development.
        if (!str_starts_with($this->shopUrl, 'https://')) {
            $shiplico->webhookEndpoints->list();

            return;
        }

        $salesChannelId = $event->getSalesChannelId();
        $path = $this->urls->generate('api.action.shiplico.webhook', ['salesChannelId' => $salesChannelId]);
        $endpoint = ['url' => rtrim($this->shopUrl, '/') . $path, 'events' => self::EVENTS];

        $id = $this->settings->webhookId($salesChannelId);
        if ($id !== '') {
            try {
                $shiplico->webhookEndpoints->update($id, $endpoint);

                return;
            } catch (NotFoundException) {
                // The address was deleted in Shiplico, or the key opens another shop.
            }
        }

        $created = $shiplico->webhookEndpoints->create($endpoint);
        $event->setValue(Settings::WEBHOOK_ID, $created->id);
        $event->setValue(Settings::WEBHOOK_SECRET, $created->secret);
    }
}
