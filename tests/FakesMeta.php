<?php

namespace Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** A pretend Meta: made-up credentials, and answers set per edge ("account", "campaigns", "adsets", "ads", "insights"). */
trait FakesMeta
{
    protected const TOKEN = 'EAAfakefakefakefakefakefakefakefake';

    protected const APP_SECRET = 'fake-app-secret-0123456789';

    /** edge => rows, or a function of the request returning a response */
    protected array $meta = [];

    protected function fakeMeta(array $answers = []): void
    {
        config(['scout.meta.access_token' => self::TOKEN, 'scout.meta.app_secret' => self::APP_SECRET, 'scout.meta.ad_account_ids' => ['act_1']]);
        // A folder per test process: the devbox's own collector, or another test run, may hold the real locks.
        is_dir($locks = sys_get_temp_dir().'/scout-tests-'.getmypid()) || mkdir($locks);
        config(['scout.meta.lock_dir' => $locks]);
        Sleep::fake();
        $this->meta = $answers;
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => function (Request $request) {
            $last = basename(parse_url($request->url(), PHP_URL_PATH));
            $edge = $last === 'act_1' ? 'account' : $last;
            $answer = $this->meta[$edge] ?? ($edge === 'account' ? $this->account() : []);

            return $answer instanceof \Closure ? $answer($request) : Http::response($edge === 'account' ? $answer : ['data' => $answer]);
        }]);
    }

    protected function account(array $attrs = []): array
    {
        return $attrs + ['id' => 'act_1', 'name' => 'Hospital', 'account_status' => 1, 'disable_reason' => 0, 'is_prepay_account' => false,
            'balance' => '723041', 'amount_spent' => '10399714', 'spend_cap' => '20000000', 'currency' => 'INR', 'timezone_name' => 'Asia/Calcutta'];
    }

    protected function insightRow(array $attrs = []): array
    {
        return $attrs + ['ad_id' => '111', 'ad_name' => 'Ad', 'adset_id' => '11', 'adset_name' => 'Set', 'campaign_id' => '1', 'campaign_name' => 'Campaign',
            'objective' => 'OUTCOME_ENGAGEMENT', 'date_start' => now()->toDateString(), 'spend' => '123.45', 'impressions' => '1000', 'reach' => '800', 'frequency' => '1.25',
            'clicks' => '20', 'inline_link_clicks' => '7', 'ctr' => '2', 'cpc' => '6.1725', 'cpm' => '123.45',
            'actions' => [['action_type' => 'post_engagement', 'value' => '40'], ['action_type' => 'link_click', 'value' => '7']],
            'quality_ranking' => 'AVERAGE', 'engagement_rate_ranking' => 'ABOVE_AVERAGE', 'conversion_rate_ranking' => 'UNKNOWN'];
    }

    /** The structure of one running campaign. */
    protected function structure(array $campaign = [], array $adSet = [], array $ad = []): array
    {
        $active = ['status' => 'ACTIVE', 'effective_status' => 'ACTIVE'];

        return [
            'campaigns' => [$campaign + ['id' => '1', 'name' => 'Campaign', 'objective' => 'OUTCOME_ENGAGEMENT', 'start_time' => '2026-12-01T04:30:00+0000'] + $active],
            'adsets' => [$adSet + ['id' => '11', 'campaign_id' => '1', 'name' => 'Set', 'start_time' => '2026-12-01T04:30:00+0000', 'daily_budget' => '40000', 'lifetime_budget' => '0'] + $active],
            'ads' => [$ad + ['id' => '111', 'campaign_id' => '1', 'adset_id' => '11', 'name' => 'Ad'] + $active],
        ];
    }

    protected function metaError(int $code, string $message = 'Something', int $status = 400, array $more = [])
    {
        return Http::response(['error' => ['code' => $code, 'message' => $message] + $more], $status);
    }
}
