<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Subscriber;

use Shiplico\Shopware\Delivery\DeliveryModeField;
use Shiplico\Shopware\Settings\Settings;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\Event\SystemConfigMultipleChangedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Reads the delivery modes when the merchant saves a key.
 */
#[AsEventListener]
final readonly class DeliveryModeSubscriber
{
    public function __construct(
        private DeliveryModeField $field,
    ) {
    }

    public function __invoke(SystemConfigMultipleChangedEvent $event): void
    {
        if (\array_key_exists(Settings::API_KEY, $event->getConfig())) {
            $this->field->update(Context::createCLIContext());
        }
    }
}
