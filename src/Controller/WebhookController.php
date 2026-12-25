<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Controller;

use Shiplico\Exception\SignatureVerificationException;
use Shiplico\Shopware\Settings\Settings;
use Shiplico\Webhook;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class WebhookController
{
    public function __construct(
        private Settings $settings,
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
            Webhook::constructEvent($request->getContent(), $headers, $this->settings->webhookSecret($salesChannelId));
        } catch (SignatureVerificationException) {
            return new Response(status: Response::HTTP_UNAUTHORIZED);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
