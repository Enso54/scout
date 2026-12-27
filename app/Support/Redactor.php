<?php

namespace App\Support;

/** Takes tokens, secrets and any web address out of a text, so an error can be kept or logged. */
final class Redactor
{
    public static function clean(string $text, int $limit = 500): string
    {
        $token = (string) config('scout.meta.access_token');
        $secret = (string) config('scout.meta.app_secret');
        $secrets = array_filter([
            $token, $secret, $token !== '' && $secret !== '' ? hash_hmac('sha256', $token, $secret) : '',
            (string) config('scout.google.client_secret'), (string) config('scout.google.refresh_token'),
        ]);
        foreach ($secrets as $value) {
            $text = str_replace([$value, rawurlencode($value)], '[redacted]', $text);
        }
        $text = preg_replace('~\bhttps?:(//|\\\\/\\\\/)\S+~i', '[address removed]', $text) ?? '';
        $text = preg_replace('~(access_token|refresh_token|appsecret_proof|client_secret|authorization)(["\']?\s*[=:]\s*["\']?)(Bearer\s+)?[^\s&"\',}]+~i', '$1$2[redacted]', $text) ?? '';
        // Anything else shaped like a Meta token, or a Google access token, refresh token or client secret.
        $text = preg_replace('~\bEAA[A-Za-z0-9]{20,}|\bya29\.[\w.\-]+|\b1//[\w\-]{10,}|\bGOCSPX-[\w\-]+~', '[redacted]', $text) ?? '';

        return mb_substr($text, 0, $limit);
    }
}
