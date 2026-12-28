<?php

declare(strict_types=1);

namespace LaVolta\Http;

/**
 * The address of the visitor, used to count attempts. Only the address of the connection: headers such as
 * X-Forwarded-For are written by whoever sends the request. Behind a proxy it is the proxy's address: to be
 * checked on the hosting.
 */
final class ClientAddress
{
    /** @param array<string, mixed> $server the server variables; '' when there is no address */
    public static function of(array $server): string
    {
        $address = $server['REMOTE_ADDR'] ?? '';
        return is_string($address) ? $address : '';
    }
}
