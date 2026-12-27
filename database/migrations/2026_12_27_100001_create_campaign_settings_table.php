<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Our own settings per campaign, apart from the collected data. Keyed on the campaign ID: names repeat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_settings', function (Blueprint $table) {
            $table->string('campaign_id', 40)->primary();
            $table->boolean('always_on')->default(false);
            $table->timestamps();
        });
        // "Be Fast Awareness - March 2026". Another campaign has the same name.
        DB::table('campaign_settings')->insert(['campaign_id' => '120240123008670142', 'always_on' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_settings');
    }
};
