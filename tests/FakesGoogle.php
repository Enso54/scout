<?php

namespace Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** A pretend Google Ads: made-up credentials, and answers per kind of query (see kind()). */
trait FakesGoogle
{
    protected const ACCESS = 'ya29.fake-access-token_0123456789';

    protected const REFRESH = '1//0fakefakefake-refresh_token';

    protected const CLIENT_SECRET = 'GOCSPX-fakefakefakefake';

    protected const CUSTOMER = '4931823592';

    /** kind => rows, or a function of the request returning a response */
    protected array $google = [];

    /** The answer of the sign-in, when not the usual token. */
    protected ?\Closure $signIn = null;

    /** The kinds of query asked for, in order. */
    protected array $queries = [];

    protected function fakeGoogle(array $answers = []): void
    {
        config(['scout.google.client_id' => 'fake-client-id', 'scout.google.client_secret' => self::CLIENT_SECRET, 'scout.google.refresh_token' => self::REFRESH, 'scout.google.ad_account_ids' => [self::CUSTOMER]]);
        is_dir($locks = sys_get_temp_dir().'/scout-tests-'.getmypid()) || mkdir($locks);
        config(['scout.lock_dir' => $locks]);
        Sleep::fake();
        $this->google = $answers;
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/token' => fn (Request $r) => $this->signIn ? ($this->signIn)($r) : Http::response(['access_token' => self::ACCESS, 'expires_in' => 3599, 'token_type' => 'Bearer']),
            'googleads.googleapis.com/*' => function (Request $r) {
                $this->queries[] = $kind = $this->kind($r['query']);
                $answer = $this->google[$kind] ?? [];

                return $answer instanceof \Closure ? $answer($r) : $this->stream($answer);
            },
        ]);
    }

    /** "campaigns", "ads", "asset_groups" (lists with today), "..._days" (history), "ad_groups", "conversion_actions", "customer". */
    protected function kind(string $query): string
    {
        preg_match('/^SELECT (.+) FROM (\w+)/', $query, $m);
        $days = str_contains($m[1], 'segments.date') ? '_days' : '';

        return ['campaign' => 'campaigns', 'ad_group_ad' => 'ads', 'asset_group' => 'asset_groups', 'ad_group' => 'ad_groups', 'conversion_action' => 'conversion_actions', 'customer' => 'customer'][$m[2]].$days;
    }

    /** As searchStream answers: a list of batches. */
    protected function stream(array ...$batches)
    {
        return Http::response(array_map(fn (array $rows) => ['results' => $rows, 'requestId' => 'req-1'], $batches));
    }

    protected function googleError(int $code, string $status, string $category, string $error, string $message = 'Something')
    {
        return Http::response([['error' => ['code' => $code, 'status' => $status, 'message' => 'Generic text', 'details' => [[
            '@type' => 'type.googleapis.com/google.ads.googleads.v26.errors.GoogleAdsFailure', 'requestId' => 'REQ42', 'errors' => [['errorCode' => [$category => $error], 'message' => $message]],
        ]]]]], $code);
    }

    protected function metrics(int $micros = 123_456_789, array $attrs = []): array
    {
        return $attrs + ['costMicros' => (string) $micros, 'impressions' => '1000', 'clicks' => '20', 'conversions' => 1.5, 'conversionsValue' => 3, 'videoTrueviewViews' => '7'];
    }

    protected function campaignRow(array $campaign = [], array $metrics = [], array $budget = []): array
    {
        return [
            'customer' => ['id' => self::CUSTOMER, 'descriptiveName' => 'Dr.Vanchilingam Hospital', 'status' => 'ENABLED', 'currencyCode' => 'INR', 'timeZone' => 'Asia/Calcutta'],
            'campaign' => $campaign + ['id' => '1', 'name' => 'Search', 'advertisingChannelType' => 'SEARCH', 'status' => 'ENABLED', 'servingStatus' => 'SERVING', 'primaryStatus' => 'ELIGIBLE', 'startDateTime' => '2026-12-01 09:30:00'],
            'campaignBudget' => $budget + ['period' => 'DAILY', 'amountMicros' => '500000000'],
            'metrics' => $metrics ?: $this->metrics(),
        ];
    }

    protected function adRow(array $ad = [], array $more = []): array
    {
        return $more + [
            'campaign' => ['id' => '1', 'name' => 'Search', 'advertisingChannelType' => 'SEARCH'],
            'adGroup' => ['id' => '11', 'name' => 'Group', 'type' => 'SEARCH_STANDARD', 'status' => 'ENABLED', 'primaryStatus' => 'ELIGIBLE'],
            'adGroupAd' => $ad + ['ad' => ['id' => '111', 'type' => 'RESPONSIVE_SEARCH_AD', 'responsiveSearchAd' => ['headlines' => [['text' => 'Best Neuro Hospital']]]],
                'status' => 'ENABLED', 'primaryStatus' => 'ELIGIBLE', 'policySummary' => ['approvalStatus' => 'APPROVED', 'reviewStatus' => 'REVIEWED']],
            'metrics' => $this->metrics(),
        ];
    }

    protected function assetGroupRow(array $metrics = []): array
    {
        return ['campaign' => ['id' => '2', 'name' => 'Max', 'advertisingChannelType' => 'PERFORMANCE_MAX'], 'assetGroup' => ['id' => '21', 'name' => 'Stroke Care', 'status' => 'ENABLED', 'primaryStatus' => 'ELIGIBLE'], 'metrics' => $metrics ?: $this->metrics()];
    }

    /** One Search campaign with an ad, and one Performance Max campaign with an asset group. */
    protected function googleAccount(): array
    {
        return [
            'campaigns' => [$this->campaignRow(), $this->campaignRow(['id' => '2', 'name' => 'Max', 'advertisingChannelType' => 'PERFORMANCE_MAX'], $this->metrics(50_000_000))],
            'ads' => [$this->adRow()], 'asset_groups' => [$this->assetGroupRow($this->metrics(50_000_000))],
        ];
    }
}
