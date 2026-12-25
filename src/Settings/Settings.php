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

    public function __construct(
        private SystemConfigService $config,
    ) {
    }

    public function apiKey(?string $salesChannelId): string
    {
        return trim($this->config->getString(self::API_KEY, $salesChannelId));
    }
}
