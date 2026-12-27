<?php

/*
 * Cloudflare's address ranges (copied from Suvadi): only requests from these may tell Scout the visitor's real IP
 * (X-Forwarded-For), which the login rate limits and the audit log use. Production sits behind Cloudflare at
 * scout.vanchilingam.com. Source: https://www.cloudflare.com/ips/ — check once a year.
 * Set TRUSTED_PROXIES in the server environment to override (comma separated).
 */
$override = getenv('TRUSTED_PROXIES') ?: ($_SERVER['TRUSTED_PROXIES'] ?? ($_ENV['TRUSTED_PROXIES'] ?? ''));
if ($override !== '') {
    return array_values(array_filter(array_map('trim', explode(',', $override))));
}

return [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
    '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
    '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
    '2a06:98c0::/29', '2c0f:f248::/32',
];
