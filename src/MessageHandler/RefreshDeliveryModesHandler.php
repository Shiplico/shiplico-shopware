<?php

declare(strict_types=1);

namespace Shiplico\Shopware\MessageHandler;

use Shiplico\Shopware\Delivery\DeliveryModeField;
use Shiplico\Shopware\Message\RefreshDeliveryModes;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RefreshDeliveryModesHandler
{
    public function __construct(
        private DeliveryModeField $field,
    ) {
    }

    public function __invoke(RefreshDeliveryModes $message): void
    {
        $this->field->update(Context::createCLIContext());
    }
}
