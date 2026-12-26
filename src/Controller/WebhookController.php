<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Controller;

use Shiplico\Exception\SignatureVerificationException;
use Shiplico\Shopware\Message\RefreshDeliveryModes;
use Shiplico\Shopware\Message\ShipOrder;
use Shiplico\Shopware\Settings\Settings;
use Shiplico\Webhook;
use Shiplico\WebhookEvent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

final readonly class WebhookController
{
    public function __construct(
        private Settings $settings,
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * The signature replaces the authentication of the API of Shopware.
     */
    #[Route(
        path: '/api/_action/shiplico/webhook/{salesChannelId}',
        name: 'api.action.shiplico.webhook',
        requirements: ['salesChannelId' => '[0-9a-f]{32}'],
        defaults: ['salesChannelId' => null, 'auth_required' => false, '_routeScope' => ['api']],
        methods: ['POST'],
    )]
    public function __invoke(Request $request, ?string $salesChannelId): Response
    {
        /** @var array<string, list<string>> $headers */
        $headers = $request->headers->all();

        try {
            $event = Webhook::constructEvent($request->getContent(), $headers, $this->settings->webhookSecret($salesChannelId));
        } catch (SignatureVerificationException) {
            return new Response(status: Response::HTTP_UNAUTHORIZED);
        }

        if ($event->type === WebhookEvent::DELIVERY_MODES_UPDATED) {
            $this->bus->dispatch(new RefreshDeliveryModes());

            return new Response(status: Response::HTTP_NO_CONTENT);
        }

        $parcel = $event->data;
        // The number of a specimen does not exist at the carrier.
        if ($event->type === 'label.created' && !$parcel['simulated'] && !$parcel['isReturn'] && $parcel['trackingNumber'] !== null) {
            $this->bus->dispatch(new ShipOrder($parcel['order']['id'], $parcel['order']['reference'], $parcel['trackingNumber']));
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
