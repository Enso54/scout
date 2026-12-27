<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Google Ads in the same tables as Meta (platform = google). An ad group or a Performance Max asset group is a row in
 * ad_sets. On Google, `effective_status` holds the primary status. Google's money is saved in the units of these
 * tables: budgets in paise, spend in rupees.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['ad_accounts', 'ad_account_history'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('status', 40)->nullable()); // Google's; Meta uses account_status
        }
        Schema::table('campaigns', function (Blueprint $table) {
            $table->string('channel_type', 40)->nullable(); // App\Support\ChannelType
            $table->string('serving_status', 40)->nullable();
            $table->json('status_reasons')->nullable();
        });
        Schema::table('ad_sets', function (Blueprint $table) {
            $table->string('type', 40)->nullable(); // Google's ad group type, or ASSET_GROUP
            $table->json('status_reasons')->nullable();
        });
        Schema::table('ads', function (Blueprint $table) {
            $table->string('type', 40)->nullable();
            $table->string('approval_status', 40)->nullable();
            $table->string('review_status', 40)->nullable();
            $table->json('status_reasons')->nullable();
        });
        Schema::table('ad_insights_daily', function (Blueprint $table) {
            // "campaign": the whole campaign's figures, for Performance Max, which has no ads. Its ad_id is
            // "campaign-<id>" and it has no ad set. A campaign has rows of one level only, so sums never count twice.
            $table->string('level', 20)->default('ad');
            $table->decimal('conversions', 14, 2)->nullable();
            $table->decimal('conversions_value', 14, 2)->nullable();
            $table->unsignedBigInteger('video_views')->nullable();
        });

        // A Performance Max campaign's figures per asset group: detail for its page, never added to the totals.
        Schema::create('asset_group_insights_daily', function (Blueprint $table) {
            $table->id();
            $table->string('ad_set_id', 40); // the asset group
            $table->date('date');
            $table->string('campaign_id', 40);
            $table->string('ad_account_id', 40);
            $table->decimal('spend', 14, 2)->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->decimal('conversions', 14, 2)->nullable();
            $table->decimal('conversions_value', 14, 2)->nullable();
            $table->dateTime('fetched_at');
            $table->unique(['ad_set_id', 'date']);
            $table->index(['campaign_id', 'date']);
        });

        Schema::create('conversion_actions', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->string('ad_account_id', 40)->index();
            $table->string('name', 500)->nullable();
            $table->string('status', 40)->nullable();
            $table->string('type', 60)->nullable();
            $table->string('category', 60)->nullable();
            $table->boolean('primary_for_goal')->nullable();
            $table->boolean('in_conversions')->nullable(); // counted in the "conversions" figure
            $table->dateTime('last_received_at')->nullable(); // the tag last fired
            $table->date('last_conversion_date')->nullable();
            $table->dateTime('fetched_at');
        });

        // Requests sent per day and hour, whatever their answer. Google's daily limit slides over 24 hours.
        Schema::create('api_usage', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);
            $table->date('day');
            $table->unsignedTinyInteger('hour');
            $table->unsignedInteger('calls')->default(0);
            $table->unique(['platform', 'day', 'hour']);
        });

        Schema::table('collector_runs', function (Blueprint $table) {
            $table->boolean('refreshed_lists')->default(false); // Google's once-a-day lists
        });
    }

    public function down(): void
    {
        foreach (['api_usage', 'conversion_actions', 'asset_group_insights_daily'] as $table) {
            Schema::dropIfExists($table);
        }
        $added = [
            'collector_runs' => ['refreshed_lists'], 'ad_insights_daily' => ['level', 'conversions', 'conversions_value', 'video_views'],
            'ads' => ['type', 'approval_status', 'review_status', 'status_reasons'], 'ad_sets' => ['type', 'status_reasons'],
            'campaigns' => ['channel_type', 'serving_status', 'status_reasons'], 'ad_account_history' => ['status'], 'ad_accounts' => ['status'],
        ];
        foreach ($added as $table => $columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
        }
    }
};
