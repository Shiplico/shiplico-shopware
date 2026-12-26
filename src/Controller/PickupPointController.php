<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Controller;

use Shiplico\Exception\ApiConnectionException;
use Shiplico\Exception\ApiErrorException;
use Shiplico\Exception\NotFoundException;
use Shiplico\PickupPoint;
use Shiplico\Shopware\Order\OrderReader;
use Shiplico\Shopware\Order\PickupPoints;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Answers to the map of the buyer. Only the buyer knows the deep link code of the order.
 */
#[Route(path: '/shiplico/orders/{deepLinkCode}/pickup-points', requirements: ['deepLinkCode' => '[\w-]{16,64}'], defaults: ['_routeScope' => ['storefront'], '_noStore' => true])]
final readonly class PickupPointController
{
    public function __construct(
        private OrderReader $orders,
        private PickupPoints $points,
    ) {
    }

    #[Route(name: 'frontend.shiplico.pickup-points', methods: ['GET'])]
    public function find(Request $request, string $deepLinkCode, Context $context): JsonResponse
    {
        $order = $this->orders->findByDeepLinkCode($deepLinkCode, $context);
        if ($order === null) {
            return new JsonResponse(status: Response::HTTP_NOT_FOUND);
        }
        if (!$this->points->canChange($order, $context)) {
            return new JsonResponse(['status' => 'none']);
        }

        $postalCode = $this->postalCode($order, $request->query->getString('postalCode'));

        try {
            $points = $this->points->near($order, $postalCode, $context);
        } catch (NotFoundException) {
            // The delivery mode does not go to a pickup point.
            return new JsonResponse(['status' => 'none']);
        } catch (ApiConnectionException|ApiErrorException) {
            return new JsonResponse(status: Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return new JsonResponse([
            'status' => 'choice',
            'points' => array_map(static fn (PickupPoint $point): array => [
                'id' => $point->id,
                'name' => $point->name,
                'address' => PickupPoints::address($point),
                'latitude' => $point->latitude,
                'longitude' => $point->longitude,
            ], $points),
            'postalCode' => $postalCode,
            'chosen' => PickupPoints::choice($order)['label'] ?? null,
        ]);
    }

    #[Route(name: 'frontend.shiplico.pickup-points.choose', methods: ['POST'])]
    public function choose(Request $request, string $deepLinkCode, Context $context): JsonResponse
    {
        $order = $this->orders->findByDeepLinkCode($deepLinkCode, $context);
        if ($order === null) {
            return new JsonResponse(status: Response::HTTP_NOT_FOUND);
        }
        if (!$this->points->canChange($order, $context)) {
            return new JsonResponse(status: Response::HTTP_CONFLICT);
        }

        $body = $request->getPayload();

        try {
            $points = $this->points->near($order, $this->postalCode($order, $body->getString('postalCode')), $context);
        } catch (ApiConnectionException|ApiErrorException) {
            return new JsonResponse(status: Response::HTTP_SERVICE_UNAVAILABLE);
        }

        // The browser of the buyer sends the number, so it must be one of the real points.
        $number = $body->getString('point');
        foreach ($points as $point) {
            if ($point->id === $number) {
                $label = $this->points->choose($order, $point, $context);

                return $label === null ? new JsonResponse(status: Response::HTTP_CONFLICT) : new JsonResponse(['chosen' => $label]);
            }
        }

        return new JsonResponse(status: Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function postalCode(OrderEntity $order, string $typed): string
    {
        return mb_substr(trim($typed), 0, 20) ?: (string) $this->orders->waitingDelivery($order)?->getShippingOrderAddress()?->getZipcode();
    }
}
