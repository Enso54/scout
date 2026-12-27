<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the collector knows about the ad accounts. Everything is keyed on the platform's own ID, never on names.
 * Columns ending in _paise are paise, as Meta sends account money and budgets; `spend` is rupees, as in Insights.
 * `platform` is "meta" for now; Google Ads joins the same tables in step 4.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One row per collector or backfill run. The dashboard's "updated N min ago" comes from here.
        Schema::create('collector_runs', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('kind', 20); // collect, backfill
            $table->string('status', 20); // running, success, stopped (rate limit), failed
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->unsignedInteger('api_calls')->default(0);
            $table->boolean('refreshed_recent_days')->default(false);
            $table->string('error', 1000)->nullable(); // redacted (App\Meta\Redactor)
            $table->json('stats')->nullable();
            $table->index(['platform', 'kind', 'status', 'finished_at']);
        });

        $account = function (Blueprint $table) {
            $table->unsignedSmallInteger('account_status')->nullable();
            $table->unsignedSmallInteger('disable_reason')->nullable();
            $table->boolean('is_prepay_account')->nullable();
            $table->bigInteger('balance_paise')->nullable();
            $table->bigInteger('amount_spent_paise')->nullable(); // since the spending limit was set or reset
            $table->bigInteger('spend_cap_paise')->nullable(); // null: no limit
            $table->string('currency', 3)->nullable();
            $table->string('timezone', 64)->nullable();
        };
        Schema::create('ad_accounts', function (Blueprint $table) use ($account) {
            $table->string('id', 40)->primary();
            $table->string('platform', 20);
            $table->string('name')->nullable();
            $account($table);
            $table->dateTime('fetched_at');
        });
        Schema::create('ad_account_history', function (Blueprint $table) use ($account) {
            $table->id();
            $table->string('ad_account_id', 40);
            $table->foreignId('collector_run_id')->index();
            $account($table);
            $table->dateTime('recorded_at');
            $table->index(['ad_account_id', 'recorded_at']);
        });

        $common = function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->string('platform', 20);
            $table->string('ad_account_id', 40)->index();
            $table->string('name', 500)->nullable();
            $table->string('status', 40)->nullable(); // set by us in Ads Manager; UNKNOWN: only seen in insights
            $table->string('effective_status', 40)->nullable();
            $table->json('issues')->nullable();
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
        };
        Schema::create('campaigns', function (Blueprint $table) use ($common) {
            $common($table);
            $table->string('objective', 60)->nullable();
            $table->dateTime('start_time')->nullable();
            $table->dateTime('end_time')->nullable();
            $table->bigInteger('daily_budget_paise')->nullable();
            $table->bigInteger('lifetime_budget_paise')->nullable();
        });
        Schema::create('ad_sets', function (Blueprint $table) use ($common) {
            $common($table);
            $table->string('campaign_id', 40)->index();
            $table->string('optimization_goal', 60)->nullable();
            $table->dateTime('start_time')->nullable();
            $table->dateTime('end_time')->nullable();
            $table->bigInteger('daily_budget_paise')->nullable();
            $table->bigInteger('lifetime_budget_paise')->nullable();
        });
        Schema::create('ads', function (Blueprint $table) use ($common) {
            $common($table);
            $table->string('campaign_id', 40)->index();
            $table->string('ad_set_id', 40)->index();
            $table->json('review_feedback')->nullable();
        });

        // A row whenever a status or an end time changes.
        Schema::create('ad_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collector_run_id')->index();
            $table->string('entity_type', 20); // campaigns, ad_sets, ads
            $table->string('entity_id', 40);
            $table->string('field', 40);
            $table->string('old_value', 60)->nullable();
            $table->string('new_value', 60)->nullable();
            $table->dateTime('changed_at')->index();
            $table->index(['entity_type', 'entity_id']);
        });

        Schema::create('ad_insights_daily', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->string('ad_id', 40);
            $table->date('date'); // the ad account's day
            $table->string('ad_account_id', 40);
            $table->string('campaign_id', 40);
            $table->string('ad_set_id', 40);
            $table->decimal('spend', 14, 2)->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('reach')->default(0);
            $table->decimal('frequency', 12, 4)->nullable();
            $table->unsignedBigInteger('clicks')->default(0); // all clicks, as "Clicks (all)" in Ads Manager
            $table->unsignedBigInteger('link_clicks')->default(0);
            $table->decimal('ctr', 12, 4)->nullable();
            $table->decimal('cpc', 14, 4)->nullable();
            $table->decimal('cpm', 14, 4)->nullable();
            $table->json('actions')->nullable(); // as Meta sends them
            $table->string('result_type', 40)->nullable(); // App\Support\Objective
            $table->unsignedBigInteger('results')->nullable();
            $table->string('quality_ranking', 40)->nullable();
            $table->string('engagement_rate_ranking', 40)->nullable();
            $table->string('conversion_rate_ranking', 40)->nullable();
            $table->dateTime('fetched_at');
            $table->unique(['ad_id', 'date']);
            $table->index(['date', 'platform']);
            $table->index(['campaign_id', 'date']);
        });

        // Today's impressions so far, per campaign, at each run: the delivery rule compares these over time.
        Schema::create('delivery_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collector_run_id');
            $table->string('campaign_id', 40);
            $table->date('date');
            $table->unsignedBigInteger('impressions');
            $table->decimal('spend', 14, 2);
            $table->dateTime('taken_at');
            $table->unique(['collector_run_id', 'campaign_id']);
            $table->index(['campaign_id', 'taken_at']);
        });

        // Which months the history backfill has done, so it can carry on where it stopped.
        Schema::create('backfill_chunks', function (Blueprint $table) {
            $table->id();
            $table->string('ad_account_id', 40);
            $table->date('month');
            $table->date('since');
            $table->date('until');
            $table->string('status', 20); // done, refused (older than Meta keeps)
            $table->unsignedInteger('rows')->default(0);
            $table->dateTime('finished_at');
            $table->unique(['ad_account_id', 'month']);
        });
    }

    public function down(): void
    {
        foreach (['backfill_chunks', 'delivery_snapshots', 'ad_insights_daily', 'ad_changes', 'ads', 'ad_sets', 'campaigns', 'ad_account_history', 'ad_accounts', 'collector_runs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
