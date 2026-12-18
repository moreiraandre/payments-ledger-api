<?php

namespace App\Webhooks;

use RuntimeException;

/**
 * Proteção contra SSRF: o worker não deve chamar loopback, redes privadas ou link-local.
 */
final class UrlGuard
{
    public function assertSafe(string $url): void
    {
        if (config()->boolean('webhooks.allow_private_hosts')) {
            return;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            throw new RuntimeException('Invalid webhook URL.');
        }

        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException("Webhook host resolves to a private or reserved address ({$ip}).");
            }
        }
    }
}
