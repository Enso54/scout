<?php

namespace App\Google;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/** Swaps the refresh token for an access token and keeps that, encrypted, until shortly before it expires. */
class AccessToken
{
    private const URL = 'https://oauth2.googleapis.com/token';

    /** Stop using a token this many seconds before Google does. */
    private const MARGIN = 300;

    public function get(): string
    {
        try {
            $kept = Cache::get($this->key());

            return is_string($kept) ? Crypt::decryptString($kept) : $this->fetch();
        } catch (DecryptException) { // APP_KEY changed
            return $this->fetch();
        }
    }

    /** After Google refused it. */
    public function forget(): void
    {
        Cache::forget($this->key());
    }

    private function fetch(): string
    {
        $credentials = ['client_id' => (string) config('scout.google.client_id'), 'client_secret' => (string) config('scout.google.client_secret'), 'refresh_token' => (string) config('scout.google.refresh_token')];
        if (in_array('', $credentials, true)) {
            throw new GoogleException('GOOGLE_ADS_CLIENT_ID, GOOGLE_ADS_CLIENT_SECRET or GOOGLE_ADS_REFRESH_TOKEN is not set.');
        }
        try {
            $response = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(10)->timeout(30)
                ->post(self::URL, $credentials + ['grant_type' => 'refresh_token']);
        } catch (ConnectionException) {
            throw new GoogleException('Could not reach Google sign-in (network error or timeout).', transient: true);
        }
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            $why = array_filter([$response->json('error'), $response->json('error_description')], is_string(...));
            throw new GoogleException("Google sign-in answered HTTP {$response->status()}: ".(implode(', ', $why) ?: 'no access token'), transient: $response->serverError());
        }
        Cache::put($this->key(), Crypt::encryptString($token), max(1, (int) $response->json('expires_in', 3600) - self::MARGIN));

        return $token;
    }

    /** New credentials never get the old ones' token. */
    private function key(): string
    {
        return 'google-ads-access:'.hash('sha256', config('scout.google.client_id').'|'.config('scout.google.refresh_token'));
    }
}
