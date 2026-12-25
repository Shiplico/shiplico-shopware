<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Settings;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Reads the settings. Each sales channel can have its own key.
 */
final readonly class Settings
{
    public const API_KEY = 'ShiplicoShopware.config.apiKey';
    public const WEBHOOK_ID = 'ShiplicoShopware.config.webhookId';
    public const WEBHOOK_SECRET = 'ShiplicoShopware.config.webhookSecret';

    public function __construct(
        private SystemConfigService $config,
    ) {
    }

    public function apiKey(?string $salesChannelId): string
    {
        return trim($this->config->getString(self::API_KEY, $salesChannelId));
    }

    public function webhookId(?string $salesChannelId): string
    {
        $domain = $this->config->getDomain('ShiplicoShopware.config', $salesChannelId);

        // A sales channel without its own address must not change the address of the others.
        return \is_string($domain[self::WEBHOOK_ID] ?? null) ? $domain[self::WEBHOOK_ID] : '';
    }

    public function webhookSecret(?string $salesChannelId): string
    {
        return $this->config->getString(self::WEBHOOK_SECRET, $salesChannelId);
    }
}
