<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Delivery;

use Psr\Log\LoggerInterface;
use Shiplico\Exception\ExceptionInterface;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\Checkout\Shipping\ShippingMethodDefinition;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\CustomField\Aggregate\CustomFieldSet\CustomFieldSetCollection;
use Shopware\Core\System\CustomField\CustomFieldTypes;
use Shopware\Core\System\SalesChannel\SalesChannelCollection;

/**
 * The list of the shipping methods where the merchant chooses a delivery mode.
 */
final readonly class DeliveryModeField
{
    public const NAME = 'shiplico_delivery_mode';

    private const SET = 'shiplico_shipping_method';

    /**
     * @param EntityRepository<CustomFieldSetCollection> $customFieldSetRepository
     * @param EntityRepository<SalesChannelCollection> $salesChannelRepository
     */
    public function __construct(
        private DeliveryModes $modes,
        private Settings $settings,
        private EntityRepository $customFieldSetRepository,
        private EntityRepository $salesChannelRepository,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Reads the modes of every key again, then puts them in the list.
     */
    public function update(Context $context): void
    {
        $options = [];
        foreach ($this->apiKeys($context) as $apiKey) {
            try {
                foreach ($this->modes->refresh($apiKey) as $mode) {
                    $label = \sprintf('%s (%s, %s)', $mode->name, $mode->carrierName, $mode->currency);
                    $options[$mode->id] = ['value' => $mode->id, 'label' => ['en-GB' => $label, 'de-DE' => $label]];
                }
            } catch (ExceptionInterface $exception) {
                $this->logger->error('Shiplico does not give the delivery modes.', ['exception' => $exception]);

                // The old list is better than a list where some modes are missing.
                return;
            }
        }

        $this->customFieldSetRepository->upsert([[
            'id' => self::id(),
            'name' => self::SET,
            'config' => ['label' => ['en-GB' => 'Shiplico', 'de-DE' => 'Shiplico']],
            'relations' => [['id' => Uuid::fromStringToHex(self::SET . '.relation'), 'entityName' => ShippingMethodDefinition::ENTITY_NAME]],
            'customFields' => [[
                'id' => Uuid::fromStringToHex(self::NAME),
                'name' => self::NAME,
                'type' => CustomFieldTypes::SELECT,
                'config' => [
                    'componentName' => 'sw-single-select',
                    'customFieldType' => CustomFieldTypes::SELECT,
                    'customFieldPosition' => 1,
                    'label' => ['en-GB' => 'Delivery mode', 'de-DE' => 'Versandoption'],
                    'helpText' => [
                        'en-GB' => 'Shiplico gives the price of this shipping method for each cart.',
                        'de-DE' => 'Shiplico liefert den Preis dieser Versandart für jeden Warenkorb.',
                    ],
                    'options' => array_values($options),
                ],
            ]],
        ]], $context);
    }

    public static function id(): string
    {
        return Uuid::fromStringToHex(self::SET);
    }

    /**
     * @return list<string>
     */
    private function apiKeys(Context $context): array
    {
        $keys = [$this->settings->apiKey(null)];
        foreach ($this->salesChannelRepository->search(new Criteria(), $context)->getEntities() as $salesChannel) {
            $keys[] = $this->settings->apiKey($salesChannel->getId());
        }

        return array_values(array_unique(array_filter($keys)));
    }
}
