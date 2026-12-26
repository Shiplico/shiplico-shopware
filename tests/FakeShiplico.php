<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Tests;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Answers in place of Shiplico and remembers the calls.
 */
final class FakeShiplico implements ClientInterface
{
    public const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    /** @var list<array{method: string, path: string, body: mixed, query?: string}> */
    public array $calls = [];

    /** @var list<array<string, mixed>> */
    public array $modes = [];

    /** @var list<int> */
    public array $statuses = [];

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        $this->calls[] = ['method' => $request->getMethod(), 'path' => $path, 'body' => json_decode((string) $request->getBody(), true)]
            + ($path === '/pickup-points' ? ['query' => $request->getUri()->getQuery()] : []);

        $body = match (true) {
            str_starts_with($path, '/pickup-points') => ['member' => [['id' => '066974', 'network' => 'mondial_relay', 'name' => 'Corner Shop', 'address' => '8 Test Street', 'postalCode' => '78701', 'city' => 'Austin', 'latitude' => 30.27, 'longitude' => -97.74]], 'totalItems' => 1],
            $path === '/delivery-modes' => ['member' => $this->modes, 'totalItems' => \count($this->modes)],
            str_starts_with($path, '/orders') => ['id' => '7', 'reference' => '10007', 'status' => 'ready', 'problems' => [], 'parcels' => [], 'placedAt' => '2026-12-25T10:00:00+00:00', 'importedAt' => '2026-12-25T10:00:00+00:00'],
            'GET' === $request->getMethod() => ['member' => [], 'totalItems' => 0],
            default => ['id' => '0199f0c5-7d3e-7b1a-9c1d-2f4e6a8b0c1d', 'url' => 'https://shop.example.com', 'events' => ['label.created'], 'paused' => false, 'secret' => self::SECRET],
        };

        return new Response(array_shift($this->statuses) ?? 200, ['Content-Type' => 'application/ld+json'], json_encode($body, \JSON_THROW_ON_ERROR));
    }
}
