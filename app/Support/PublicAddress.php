<?php

namespace App\Support;

use InvalidArgumentException;

/** Sellers choose where statuses are sent: this keeps our server from calling its own network. */
class PublicAddress
{
    /** @return array<string, mixed> options that force the connection to the address that was checked, without following a redirection */
    public function options(string $url): array
    {
        $parts = parse_url($url);
        if (config('stores.private_addresses') && in_array($parts['scheme'] ?? '', ['http', 'https'], true)) {
            return ['allow_redirects' => false];
        }
        $host = $parts['host'] ?? '';
        if (($parts['scheme'] ?? '') !== 'https' || ($parts['port'] ?? 443) !== 443 || isset($parts['user']) || ! str_contains($host, '.') || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            throw new InvalidArgumentException('Not a public address');
        }
        $ips = $this->resolve($host);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                throw new InvalidArgumentException('Not a public address');
            }
        }
        if ($ips === []) {
            throw new InvalidArgumentException('Unknown address');
        }

        return ['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ["$host:443:{$ips[0]}"]]];
    }

    public function accepts(string $url): bool
    {
        try {
            $this->options($url);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    /** @return list<string> */
    protected function resolve(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }
}
