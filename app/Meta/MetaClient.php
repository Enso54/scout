<?php

namespace App\Meta;

use App\Support\AdsClient;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Read-only access to the Meta Marketing API: it can only GET.
 *
 * - The token travels in the Authorization header, never in the URL, with an appsecret_proof.
 * - Paging builds each request from the `after` cursor. Meta's paging.next URL holds the token, so it is never
 *   followed or kept, only checked for being there.
 * - Meta's usage headers are read after every call: above 75% it waits between calls, above 95% it stops the run.
 * - Errors are thrown as MetaException with a redacted message, without the original exception (which has the URL).
 */
class MetaClient implements AdsClient
{
    private const BASE = 'https://graph.facebook.com/';

    private const TRIES = 3;

    /** Meta's "too many calls" error codes. */
    private const RATE_LIMIT_CODES = [4, 17, 32, 613];

    private int $calls = 0;

    /** The highest usage (percent) in the last response's headers. */
    private float $usage = 0;

    public function calls(): int
    {
        return $this->calls;
    }

    public function usage(): float
    {
        return $this->usage;
    }

    public function limitUsed(): string
    {
        return "rate limit {$this->usage}% used";
    }

    /** One object. */
    public function get(string $path, array $params = []): array
    {
        return $this->request($path, $params);
    }

    /**
     * Every page of a list, one page at a time (so memory stays small).
     *
     * @return Generator<int, list<array<string, mixed>>>
     */
    public function pages(string $path, array $params = []): Generator
    {
        $after = null;
        do {
            $body = $this->request($path, $params + ($after === null ? [] : ['after' => $after]));
            $more = isset($body['paging']['next']);
            $next = $body['paging']['cursors']['after'] ?? null;
            $rows = $body['data'] ?? [];
            unset($body);
            if ($rows !== []) {
                yield $rows;
            }
            // Stopping quietly here would look like a complete list.
            if ($more && ($next === null || $next === $after)) {
                throw new MetaException('Meta said there are more pages but gave no new cursor.');
            }
            $after = $next;
        } while ($more);
    }

    private function request(string $path, array $params): array
    {
        $token = (string) config('scout.meta.access_token');
        $secret = (string) config('scout.meta.app_secret');
        if ($token === '' || $secret === '') {
            throw new MetaException('META_ACCESS_TOKEN or META_APP_SECRET is not set.');
        }
        $query = array_map(fn ($v) => is_array($v) ? json_encode($v) : $v, $params) + ['appsecret_proof' => hash_hmac('sha256', $token, $secret)];

        for ($try = 1; ; $try++) {
            $this->respectRateLimit();
            $this->calls++;
            try {
                $response = Http::baseUrl(self::BASE.config('scout.meta.graph_version'))
                    ->withToken($token)->acceptJson()->withoutRedirecting()->connectTimeout(10)->timeout(90)
                    ->get($path, $query);
                $this->readUsage($response);
                if ($response->successful() && is_array($response->json())) {
                    return $response->json();
                }
                $error = $this->error($response);
            } catch (ConnectionException) {
                // Its message holds the URL: say only what happened.
                $error = new MetaException('Could not reach Meta (network error or timeout).', transient: true);
            }
            if (! $error->transient || $try >= self::TRIES) {
                throw $error;
            }
            Sleep::for($try * $try * 3)->seconds();
        }
    }

    private function respectRateLimit(): void
    {
        if ($this->usage > config('scout.meta.stop_above')) {
            throw new RateLimitException("Stopped: Meta's rate limit is {$this->usage}% used (Scout stops above ".config('scout.meta.stop_above').'%).');
        }
        if ($this->usage > config('scout.meta.slow_down_above')) {
            // 10 seconds just above 75%, 30 seconds near 95%.
            Sleep::for((int) min(30, 10 + ($this->usage - config('scout.meta.slow_down_above'))))->seconds();
        }
    }

    /** The highest percentage in Meta's usage headers. A response without them keeps the last known value. */
    private function readUsage(Response $response): void
    {
        $found = [];
        foreach (['x-business-use-case-usage', 'x-ad-account-usage', 'x-app-usage', 'x-fb-ads-insights-throttle'] as $header) {
            $data = json_decode((string) $response->header($header), true);
            if (! is_array($data)) {
                continue;
            }
            array_walk_recursive($data, function ($value, $key) use (&$found) {
                if (is_numeric($value) && in_array($key, ['call_count', 'total_cputime', 'total_time', 'acc_id_util_pct', 'app_id_util_pct'], true)) {
                    $found[] = (float) $value;
                }
            });
        }
        if ($found !== []) {
            $this->usage = max($found);
        }
    }

    private function error(Response $response): MetaException
    {
        $error = $response->json('error');
        $error = is_array($error) ? $error : [];
        $code = (int) ($error['code'] ?? 0);
        $subcode = (int) ($error['error_subcode'] ?? 0);
        $text = trim(($error['message'] ?? 'no message').' '.($error['error_user_msg'] ?? ''));
        $message = "Meta answered HTTP {$response->status()}, error {$code}".($subcode ? "/{$subcode}" : '').": {$text}";

        if ($response->status() === 429 || in_array($code, self::RATE_LIMIT_CODES, true) || ($code >= 80000 && $code <= 80014)) {
            return new RateLimitException("Stopped by Meta's rate limit. {$message}", $code, $subcode);
        }

        return new MetaException($message, $code, $subcode, transient: ($error['is_transient'] ?? false) === true || in_array($code, [1, 2], true) || $response->serverError());
    }
}
