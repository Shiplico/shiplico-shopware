<?php

declare(strict_types=1);

namespace Shiplico\Shopware\Settings;

use Shopware\Core\Framework\HttpException;
use Symfony\Component\HttpFoundation\Response;

final class ConnectionException extends HttpException
{
    public static function because(\Throwable $previous): self
    {
        return new self(
            Response::HTTP_BAD_REQUEST,
            'SHIPLICO__CONNECTION_FAILED',
            'The connection to Shiplico does not work. {{ reason }}',
            ['reason' => $previous->getMessage()],
            $previous,
        );
    }
}
