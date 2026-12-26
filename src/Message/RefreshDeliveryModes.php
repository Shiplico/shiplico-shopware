<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Message;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

/**
 * The merchant changed the delivery modes in Shiplico.
 */
final readonly class RefreshDeliveryModes implements AsyncMessageInterface
{
}
