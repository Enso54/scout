<?php

namespace Tests\Feature;

use App\Meta\MetaClient;
use App\Meta\MetaException;
use App\Meta\RateLimitException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\FakesMeta;
use Tests\TestCase;

class MetaClientTest extends TestCase
{
    use FakesMeta;

    public function test_the_token_travels_in_the_header_with_a_proof_and_the_default_version(): void
    {
        $this->fakeMeta();
        app(MetaClient::class)->get('act_1', ['fields' => 'id']);

        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN)
            && str_starts_with($r->url(), 'https://graph.facebook.com/v26.0/act_1?')
            && ! str_contains($r->url(), self::TOKEN) && ! str_contains($r->url(), self::APP_SECRET)
            && $r['appsecret_proof'] === hash_hmac('sha256', self::TOKEN, self::APP_SECRET));
    }

    public function test_paging_uses_the_cursor_and_never_metas_next_url(): void
    {
        $page = fn (string $id, ?string $after) => Http::response(['data' => [['id' => $id]], 'paging' => ['cursors' => ['after' => $after ?? 'END']]
            + ($after ? ['next' => 'https://graph.facebook.com/evil-next?access_token='.self::TOKEN] : [])]);
        $this->fakeMeta(['ads' => fn (Request $r) => match ($r->data()['after'] ?? null) {
            null => $page('1', 'A'), 'A' => $page('2', 'B'), 'B' => $page('3', null),
        }]);

        $ids = [];
        foreach (app(MetaClient::class)->pages('act_1/ads', ['fields' => 'id']) as $rows) {
            $ids = [...$ids, ...array_column($rows, 'id')];
        }

        $this->assertSame(['1', '2', '3'], $ids);
        Http::assertSentCount(3);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'evil-next') || str_contains($r->url(), 'access_token'));
    }

    public function test_a_page_without_a_new_cursor_is_an_error_not_a_short_list(): void
    {
        $this->fakeMeta(['ads' => fn () => Http::response(['data' => [['id' => '1']], 'paging' => ['cursors' => ['after' => 'A'], 'next' => 'https://x']])]);

        $this->expectException(MetaException::class);
        iterator_to_array(app(MetaClient::class)->pages('act_1/ads'), false);
    }

    public function test_it_slows_down_above_75_percent(): void
    {
        $this->fakeMeta(['account' => fn () => Http::response($this->account(), 200, ['x-ad-account-usage' => json_encode(['acc_id_util_pct' => 80])])]);
        $client = app(MetaClient::class);
        $client->get('act_1');
        Sleep::assertNeverSlept();
        $client->get('act_1');

        Sleep::assertSleptTimes(1);
        $this->assertSame(80.0, $client->usage());
    }

    public function test_it_stops_above_95_percent_in_either_header(): void
    {
        $headers = [
            ['x-ad-account-usage' => json_encode(['acc_id_util_pct' => 96.5])],
            ['x-business-use-case-usage' => json_encode(['123' => [['type' => 'ads_insights', 'call_count' => 1, 'total_cputime' => 2, 'total_time' => 97, 'estimated_time_to_regain_access' => 0]]])],
        ];
        foreach ($headers as $i => $header) {
            $this->fakeMeta();
            $this->meta['account'] = fn () => Http::response($this->account(), 200, $header);
            $client = new MetaClient;
            $client->get('act_1');
            try {
                $client->get('act_1');
                $this->fail("Header $i was ignored");
            } catch (RateLimitException $e) {
                $this->assertStringContainsString('% used', $e->getMessage());
            }
            $this->assertSame(1, $client->calls());
        }
    }

    public function test_metas_too_many_calls_errors_stop_without_a_retry(): void
    {
        $this->fakeMeta(['account' => fn () => $this->metaError(80004, 'There have been too many calls')]);
        $client = app(MetaClient::class);
        try {
            $client->get('act_1');
            $this->fail();
        } catch (RateLimitException) {
            $this->assertSame(1, $client->calls());
        }
    }

    public function test_passing_trouble_is_tried_again(): void
    {
        $tries = 0;
        $this->fakeMeta(['account' => function () use (&$tries) {
            return ++$tries < 3 ? $this->metaError(2, 'Service temporarily unavailable', 500) : Http::response($this->account());
        }]);

        $this->assertSame('act_1', app(MetaClient::class)->get('act_1')['id']);
        $this->assertSame(3, $tries);
        Sleep::assertSleptTimes(2);
    }

    public function test_exceptions_hold_no_token_secret_or_address(): void
    {
        $proof = hash_hmac('sha256', self::TOKEN, self::APP_SECRET);
        $url = 'https://graph.facebook.com/v26.0/act_1?access_token='.self::TOKEN."&appsecret_proof=$proof";
        $answers = [
            fn () => $this->metaError(190, "Bad token in $url appsecret_proof=$proof ".self::TOKEN.' '.self::APP_SECRET),
            fn () => throw new ConnectException("cURL error 28: timed out for $url", new PsrRequest('GET', $url)),
        ];
        foreach ($answers as $answer) {
            $this->fakeMeta(['account' => $answer]);
            try {
                (new MetaClient)->get('act_1');
                $this->fail();
            } catch (MetaException $e) {
                $this->assertNull($e->getPrevious());
                foreach ([self::TOKEN, self::APP_SECRET, $proof, 'graph.facebook.com', 'https://'] as $secret) {
                    $this->assertStringNotContainsString($secret, (string) $e);
                }
            }
        }
    }
}
