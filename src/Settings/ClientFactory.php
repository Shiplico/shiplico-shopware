<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Settings;

use Psr\Http\Client\ClientInterface;
use Shiplico\ShiplicoClient;

final readonly class ClientFactory
{
    public function __construct(
        private ?ClientInterface $httpClient = null,
        private string $baseUrl = ShiplicoClient::API_URL,
    ) {
    }

    public function create(#[\SensitiveParameter] string $apiKey): ShiplicoClient
    {
        return new ShiplicoClient($apiKey, httpClient: $this->httpClient, baseUrl: $this->baseUrl);
    }
}
