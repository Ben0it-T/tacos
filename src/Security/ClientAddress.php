<?php
declare(strict_types=1);

namespace App\Security;

use Psr\Http\Message\ServerRequestInterface;

final class ClientAddress
{
    public const UNKNOWN = 'unknown';

    /**
     * Get the client IP address, used to limit the failed logins
     *
     * REMOTE_ADDR only: the client can forge X-Forwarded-For and similar headers.
     *
     * @param ServerRequestInterface $request
     * @return string IPv4 address, IPv6 /64 network, or "unknown"
     */
    public static function fromRequest(ServerRequestInterface $request): string
    {
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? '';

        if (!is_string($address) || filter_var($address, FILTER_VALIDATE_IP) === false) {
            return self::UNKNOWN;
        }

        $packed = (string) inet_pton($address);

        if (strlen($packed) === 4) {
            return (string) inet_ntop($packed);
        }

        // IPv4 written as IPv6 (::ffff:a.b.c.d)
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        // IPv6: a subscriber owns the whole /64
        return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }
}
