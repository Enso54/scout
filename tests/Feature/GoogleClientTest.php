<?php

namespace Tests\Feature;

use App\Google\AccessToken;
use App\Google\GoogleClient;
use App\Google\GoogleException;
use App\Google\RateLimitException;
use App\Models\ApiUsage;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\FakesGoogle;
use Tests\TestCase;

class GoogleClientTest extends TestCase
{
    use FakesGoogle;

    private const QUERY = 'SELECT customer.id FROM customer';

    private function search(): array
    {
        return app(GoogleClient::class)->search(self::CUSTOMER, self::QUERY);
    }

    private function signIns(): int
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'oauth2.googleapis.com'))->count();
    }

    public function test_the_refresh_token_is_swapped_once_and_the_access_token_kept_encrypted(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $this->fakeGoogle();
        $this->search();
        $this->search();

        $this->assertSame(1, $this->signIns());
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'oauth2') && $r->isForm() && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === self::REFRESH && $r['client_secret'] === self::CLIENT_SECRET);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://googleads.googleapis.com/v26/customers/4931823592/googleAds:searchStream' && $r->method() === 'POST'
            && $r->hasHeader('Authorization', 'Bearer '.self::ACCESS) && ! $r->hasHeader('developer-token') && ! $r->hasHeader('login-customer-id') && $r['query'] === self::QUERY);
        $key = 'google-ads-access:'.hash('sha256', 'fake-client-id|'.self::REFRESH);
        $this->assertIsString(Cache::get($key));
        $this->assertStringNotContainsString(self::ACCESS, Cache::get($key));

        // Five minutes before Google ends it, a new one is fetched.
        $this->travelTo('2026-12-20 10:54:00');
        $this->search();
        $this->assertSame(1, $this->signIns());
        $this->travelTo('2026-12-20 10:55:30');
        $this->search();
        $this->assertSame(2, $this->signIns());
    }

    public function test_the_manager_account_is_sent_only_when_set(): void
    {
        $this->fakeGoogle();
        config(['scout.google.login_customer_id' => '999']);
        $this->search();
        Http::assertSent(fn (Request $r) => $r->hasHeader('login-customer-id', '999'));
    }

    public function test_a_refused_access_token_is_renewed_once(): void
    {
        $tries = 0;
        $this->fakeGoogle(['customer' => function () use (&$tries) {
            return ++$tries === 1 ? $this->googleError(401, 'UNAUTHENTICATED', 'authenticationError', 'OAUTH_TOKEN_EXPIRED') : $this->stream([['customer' => ['id' => '1']]]);
        }]);
        $this->assertCount(1, $this->search());
        $this->assertSame([2, 2], [$tries, $this->signIns()]);

        $this->google['customer'] = fn () => $this->googleError(401, 'UNAUTHENTICATED', 'authenticationError', 'OAUTH_TOKEN_REVOKED');
        $this->expectExceptionMessage('OAUTH_TOKEN_REVOKED');
        $this->search();
    }

    public function test_rows_come_from_every_batch(): void
    {
        $this->fakeGoogle(['customer' => fn () => $this->stream([['n' => 1], ['n' => 2]], [], [['n' => 3]])]);
        $this->assertSame([1, 2, 3], array_column($this->search(), 'n'));
        $this->google['customer'] = fn () => Http::response([]); // no rows at all
        $this->assertSame([], $this->search());
    }

    public function test_a_stream_that_breaks_off_is_an_error_not_a_short_list(): void
    {
        $answers = [
            fn () => Http::response([['results' => [['n' => 1]]], ['error' => ['code' => 500, 'status' => 'INTERNAL', 'message' => 'Broke off']]]),
            fn () => Http::response('[{"results": [{"n": 1}]}'),
        ];
        foreach ($answers as $answer) {
            $this->fakeGoogle();
            $this->google['customer'] = $answer;
            try {
                $this->search();
                $this->fail();
            } catch (GoogleException $e) {
                $this->assertTrue($e->transient);
            }
        }
    }

    public function test_googles_code_text_and_request_id_are_kept(): void
    {
        $this->fakeGoogle(['customer' => fn () => $this->googleError(400, 'INVALID_ARGUMENT', 'queryError', 'UNRECOGNIZED_FIELD', 'No such field')]);
        try {
            $this->search();
            $this->fail();
        } catch (GoogleException $e) {
            $this->assertSame('Google Ads answered 400 INVALID_ARGUMENT (request REQ42): UNRECOGNIZED_FIELD: No such field', $e->getMessage());
        }
        $this->assertSame(1, ApiUsage::lastDay('google')); // no retry
    }

    public function test_resource_exhausted_stops_without_a_retry(): void
    {
        $this->fakeGoogle(['customer' => fn () => $this->googleError(429, 'RESOURCE_EXHAUSTED', 'quotaError', 'RESOURCE_EXHAUSTED', 'Too many requests. Retry in 100 seconds.')]);
        try {
            $this->search();
            $this->fail();
        } catch (RateLimitException $e) {
            $this->assertStringContainsString('RESOURCE_EXHAUSTED', $e->getMessage());
        }
        $this->assertSame(1, app(GoogleClient::class)->calls());
    }

    public function test_passing_trouble_is_tried_again_and_every_try_counts(): void
    {
        $tries = 0;
        $this->fakeGoogle(['customer' => function () use (&$tries) {
            return ++$tries < 3 ? $this->googleError(503, 'UNAVAILABLE', 'internalError', 'TRANSIENT_ERROR') : $this->stream([['n' => 1]]);
        }]);
        $this->assertCount(1, $this->search());
        $this->assertSame([3, 3], [app(GoogleClient::class)->calls(), ApiUsage::lastDay('google')]);
    }

    public function test_requests_are_counted_per_day_and_the_cap_slides_over_24_hours(): void
    {
        config(['scout.google.daily_cap' => 3]);
        $this->fakeGoogle();
        $this->travelTo('2026-12-20 15:30:00');
        $this->search();
        $this->travelTo('2026-12-21 09:00:00');
        $this->search();
        $this->search();
        $this->assertEquals(['2026-12-20' => 1, '2026-12-21' => 2], DB::table('api_usage')->groupBy('day')->selectRaw('substr(day, 1, 10) as d, sum(calls) as n')->pluck('n', 'd')->all());

        $sent = count(Http::recorded());
        try {
            $this->search();
            $this->fail();
        } catch (RateLimitException $e) {
            $this->assertStringContainsString("Scout's own daily cap: 3 of 3", $e->getMessage());
        }
        $this->assertCount($sent, Http::recorded()); // nothing sent, not even a sign-in
        $this->travelTo('2026-12-21 16:00:00'); // yesterday's request has slid out
        $this->search();
        $this->assertSame(3, ApiUsage::lastDay('google'));
    }

    public function test_a_failed_sign_in_says_why_and_costs_no_request(): void
    {
        $this->fakeGoogle();
        $this->signIn = fn () => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400);
        try {
            $this->search();
            $this->fail();
        } catch (GoogleException $e) {
            $this->assertSame('Google sign-in answered HTTP 400: invalid_grant, Token has been expired or revoked.', $e->getMessage());
        }
        $this->assertSame(0, ApiUsage::lastDay('google'));

        config(['scout.google.refresh_token' => '']);
        $this->expectExceptionMessage('GOOGLE_ADS_REFRESH_TOKEN is not set');
        app(AccessToken::class)->get();
    }

    public function test_exceptions_hold_no_token_or_secret(): void
    {
        $leak = self::ACCESS.' '.self::REFRESH.' '.self::CLIENT_SECRET.' https://googleads.googleapis.com/x';
        $this->fakeGoogle();
        $cases = [
            fn () => $this->google['customer'] = fn () => $this->googleError(400, 'INVALID_ARGUMENT', 'queryError', 'BAD', $leak),
            fn () => $this->google['customer'] = fn () => throw new ConnectException("Failed $leak", new PsrRequest('POST', 'https://googleads.googleapis.com/x')),
            function () use ($leak) {
                Cache::flush();
                $this->signIn = fn () => Http::response(['error' => 'invalid_client', 'error_description' => $leak], 401);
            },
            fn () => $this->signIn = fn () => throw new ConnectException("Failed $leak", new PsrRequest('POST', 'https://oauth2.googleapis.com/token')),
        ];
        foreach ($cases as $set) {
            $set();
            try {
                $this->search();
                $this->fail();
            } catch (GoogleException $e) {
                $this->assertNull($e->getPrevious());
                foreach ([self::ACCESS, self::REFRESH, self::CLIENT_SECRET, 'googleapis.com'] as $secret) {
                    $this->assertStringNotContainsString($secret, (string) $e);
                }
            }
        }
    }
}
