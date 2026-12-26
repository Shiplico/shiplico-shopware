<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Delivery;

use Psr\Cache\CacheItemPoolInterface;
use Shiplico\DeliveryMode;
use Shiplico\Exception\ExceptionInterface;
use Shiplico\Shopware\Settings\ClientFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Keeps a copy of the delivery modes, so the checkout does not wait for the API.
 */
final readonly class DeliveryModes
{
    private const KEY = 'shiplico.delivery_modes.';
    private const MAX_AGE = 86400;
    private const RETRY_DELAY = 300;

    public function __construct(
        private ClientFactory $clients,
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * Gives the modes that the merchant offers at the checkout.
     *
     * When the API does not answer, the checkout keeps the old modes.
     *
     * @return list<DeliveryMode>
     *
     * @throws ExceptionInterface when there is no copy yet and the API does not answer
     */
    public function all(#[\SensitiveParameter] string $apiKey): array
    {
        /** @var array{modes: list<array<string, mixed>>, expiresAt: int}|null $copy */
        $copy = $this->cache->getItem(self::item($apiKey))->get();
        if ($copy !== null && time() < $copy['expiresAt']) {
            return array_map(DeliveryMode::fromArray(...), $copy['modes']);
        }

        try {
            return $this->refresh($apiKey);
        } catch (ExceptionInterface $exception) {
            if ($copy === null) {
                throw $exception;
            }
            $this->save($apiKey, $copy['modes'], self::RETRY_DELAY);

            return array_map(DeliveryMode::fromArray(...), $copy['modes']);
        }
    }

    /**
     * Reads the modes now.
     *
     * @return list<DeliveryMode>
     *
     * @throws ExceptionInterface
     */
    public function refresh(#[\SensitiveParameter] string $apiKey): array
    {
        $modes = $this->clients->create($apiKey)->deliveryModes->list();
        $this->save($apiKey, array_map(get_object_vars(...), $modes), self::MAX_AGE);

        return $modes;
    }

    /**
     * @param list<array<string, mixed>> $modes
     */
    private function save(string $apiKey, array $modes, int $age): void
    {
        $this->cache->save($this->cache->getItem(self::item($apiKey))->set(['modes' => $modes, 'expiresAt' => time() + $age]));
    }

    /**
     * Two sales channels can have two shops in Shiplico.
     */
    private static function item(string $apiKey): string
    {
        return self::KEY . hash('xxh128', $apiKey);
    }
}
