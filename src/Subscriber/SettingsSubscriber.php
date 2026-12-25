<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Subscriber;

use Shiplico\Exception\ExceptionInterface;
use Shiplico\ShiplicoClient;
use Shiplico\Shopware\Settings\ClientFactory;
use Shiplico\Shopware\Settings\ConnectionException;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\System\SystemConfig\Event\BeforeSystemConfigMultipleChangedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Checks the key when the merchant saves it.
 */
#[AsEventListener]
final readonly class SettingsSubscriber
{
    public function __construct(
        private ClientFactory $clients,
    ) {
    }

    public function __invoke(BeforeSystemConfigMultipleChangedEvent $event): void
    {
        $key = $event->getConfig()[Settings::API_KEY] ?? null;
        if (!\is_string($key) || trim($key) === '') {
            return;
        }

        try {
            $this->connect($this->clients->create(trim($key)));
        } catch (ExceptionInterface $exception) {
            throw ConnectionException::because($exception);
        }
    }

    private function connect(ShiplicoClient $shiplico): void
    {
        $shiplico->webhookEndpoints->list();
    }
}
