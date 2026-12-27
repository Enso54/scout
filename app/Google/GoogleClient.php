<?php

namespace App\Google;

use App\Models\ApiUsage;
use App\Support\AdsClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Read-only access to the Google Ads API: it can only run GAQL queries (googleAds:searchStream).
 *
 * - Tokens travel in the Authorization header (App\Google\AccessToken). There is no developer token any more.
 * - Every request is counted in api_usage before it is sent. At Scout's own daily cap the run stops: Google's limit is
 *   shared by every copy of Scout, and each copy knows only its own requests.
 * - Errors are thrown as GoogleException with a redacted message (Google's code, text and request ID), without the
 *   original exception.
 */
class GoogleClient implements AdsClient
{
    private const BASE = 'https://googleads.googleapis.com/';

    private const TRIES = 3;

    private int $calls = 0;

    public function __construct(private readonly AccessToken $accessToken) {}

    public function calls(): int
    {
        return $this->calls;
    }

    public function limitUsed(): string
    {
        return ApiUsage::lastDay('google').' of '.config('scout.google.daily_cap').' allowed in 24 hours';
    }

    /**
     * Every row of a query, from all the batches of the stream.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $customer, string $query): array
    {
        $renewed = false;
        for ($try = 1; ; $try++) {
            try {
                $response = $this->send($customer, $query);
                if ($response->status() === 401 && ! $renewed) {
                    $renewed = true;
                    $this->accessToken->forget();
                    $response = $this->send($customer, $query);
                }

                return $this->rows($response);
            } catch (GoogleException $e) {
                if (! $e->transient || $try >= self::TRIES) {
                    throw $e;
                }
                Sleep::for($try * $try * 3)->seconds();
            }
        }
    }

    private function send(string $customer, string $query): Response
    {
        $cap = config('scout.google.daily_cap');
        if (($used = ApiUsage::lastDay('google')) >= $cap) {
            throw new RateLimitException("Stopped by Scout's own daily cap: {$used} of {$cap} Google Ads requests used in the last 24 hours.");
        }
        $token = $this->accessToken->get();
        $this->calls++;
        ApiUsage::add('google');
        $manager = (string) config('scout.google.login_customer_id');
        try {
            return Http::baseUrl(self::BASE.config('scout.google.api_version'))
                ->withToken($token)->withHeaders($manager === '' ? [] : ['login-customer-id' => $manager])
                ->acceptJson()->withoutRedirecting()->connectTimeout(10)->timeout(90)
                ->post("customers/{$customer}/googleAds:searchStream", ['query' => $query]);
        } catch (ConnectionException) {
            throw new GoogleException('Could not reach Google Ads (network error or timeout).', transient: true);
        }
    }

    /** The stream is a JSON list of batches. An error can also come after good batches: then nothing is kept. */
    private function rows(Response $response): array
    {
        $batches = $response->json();
        if (! $response->successful() || ! is_array($batches)) {
            throw $this->error($response, is_array($batches) ? $batches : []);
        }
        $rows = [];
        foreach ($batches as $batch) {
            if (! is_array($batch) || isset($batch['error'])) {
                throw $this->error($response, is_array($batch) ? $batch : []);
            }
            array_push($rows, ...($batch['results'] ?? []));
        }

        return $rows;
    }

    private function error(Response $response, array $body): GoogleException
    {
        $error = $body['error'] ?? $body[0]['error'] ?? [];
        $code = (int) ($error['code'] ?? $response->status());
        $status = (string) ($error['status'] ?? 'no status');
        $requestId = $response->header('request-id');
        $parts = [];
        foreach ($error['details'] ?? [] as $detail) {
            $requestId = $detail['requestId'] ?? $requestId;
            foreach ($detail['errors'] ?? [] as $one) {
                $codes = array_values($one['errorCode'] ?? []);
                $parts[] = trim(implode('/', array_filter($codes, is_string(...))).': '.($one['message'] ?? ''), ': ');
            }
        }
        $text = implode('; ', $parts) ?: ($error['message'] ?? ($response->successful() ? 'the answer was cut off or not JSON' : 'no message'));
        // The request ID first: a long text is cut at the end.
        $message = "Google Ads answered {$code} {$status}".($requestId ? " (request {$requestId})" : '').": {$text}";

        if ($code === 429 || $status === 'RESOURCE_EXHAUSTED') {
            return new RateLimitException("Stopped by Google's limit. {$message}");
        }

        return new GoogleException($message, transient: $code >= 500 || $response->successful() && $error === []);
    }
}
