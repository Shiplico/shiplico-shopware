<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Settings;

use Shiplico\Exception\AuthenticationException;
use Shiplico\Exception\PermissionException;
use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class ConnectionException extends HttpException
{
    public static function because(\Throwable $previous): self
    {
        $reason = match (true) {
            $previous instanceof AuthenticationException => 'The API key is missing, unknown or revoked.',
            $previous instanceof PermissionException => 'The plan of the shop does not include the API.',
            default => $previous->getMessage(),
        };

        return new self(
            Response::HTTP_BAD_REQUEST,
            'SHIPLICO__CONNECTION_FAILED',
            'The connection to Shiplico does not work. {{ reason }}',
            ['reason' => $reason],
            $previous,
        );
    }
}
