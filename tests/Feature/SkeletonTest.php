<?php

namespace Tests\Feature;

use App\Livewire\Home;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkeletonTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_shows_scout(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSeeLivewire(Home::class)
            ->assertSee('<title>Scout</title>', false)
            ->assertSee('Scout');
    }

    public function test_health_route_answers(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_app_works_in_india_time(): void
    {
        $this->assertSame('Asia/Kolkata', config('app.timezone'));
        $this->assertSame('Asia/Kolkata', now()->getTimezone()->getName());
    }

    public function test_sessions_cache_and_queue_use_the_database_outside_tests(): void
    {
        // phpunit.xml swaps these for in-memory drivers; check the shipped defaults instead.
        $example = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString("\nSESSION_DRIVER=database\n", $example);
        $this->assertStringContainsString("\nCACHE_STORE=database\n", $example);
        $this->assertStringContainsString("\nQUEUE_CONNECTION=database\n", $example);
        $this->assertStringContainsString("\nSESSION_DOMAIN=\n", $example);
    }

    public function test_meta_settings_are_read_but_empty_in_tests(): void
    {
        $this->assertSame([
            'business_id' => '',
            'ad_account_ids' => [],
            'app_id' => '',
            'app_secret' => '',
            'access_token' => '',
            'graph_version' => '',
        ], array_map(fn ($v) => $v ?? '', config('scout.meta')));
    }
}
