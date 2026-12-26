<?php

declare(strict_types=1);

namespace Shiplico\Shopware;

use Shiplico\Exception\ExceptionInterface;
use Shiplico\ShiplicoClient;
use Shiplico\Shopware\Delivery\DeliveryModeField;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;

// The archive that the administration imports contains the libraries.
if (is_file(\dirname(__DIR__) . '/vendor/autoload.php')) {
    require_once \dirname(__DIR__) . '/vendor/autoload.php';
}

final class ShiplicoShopware extends Plugin
{
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        $config = $this->container?->get(SystemConfigService::class);
        if ($uninstallContext->keepUserData() || !$config instanceof SystemConfigService) {
            return;
        }

        $fields = $this->container->get('custom_field_set.repository');
        if ($fields instanceof EntityRepository) {
            $fields->delete([['id' => DeliveryModeField::id()]], $uninstallContext->getContext());
        }

        $key = $config->getString(Settings::API_KEY);
        $endpointId = $config->getString(Settings::WEBHOOK_ID);
        if ($key === '' || $endpointId === '') {
            return;
        }

        try {
            (new ShiplicoClient($key))->webhookEndpoints->delete($endpointId);
        } catch (ExceptionInterface) {
            // The merchant can delete the address in Shiplico.
        }
    }
}
