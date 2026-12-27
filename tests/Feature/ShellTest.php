<?php

namespace Tests\Feature;

use App\Support\Sidebar;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** The app shell: sidebar, phone tab bar, account menu, placeholder pages (docs/design.md, Scout differences). */
class ShellTest extends TestCase
{
    public function test_the_menu_tabs_and_account_menu(): void
    {
        $res = $this->actingAs($this->user())->get('/alerts')->assertOk();

        // Sidebar: all five pages, Alerts marked as the current one.
        $res->assertSeeInOrder(['id="sidebar"', 'Alerts', 'Analytics', 'Campaigns', 'Settings', 'Audit log'], false)
            ->assertSee('lg:w-[260px]', false)->assertSee('lg:data-collapsed:w-16', false)
            ->assertSee('aria-current="page"', false);
        // Phone tab bar: Alerts, Analytics, Campaigns, More; Settings and Audit log in the More sheet.
        $res->assertSeeInOrder(['aria-label="Main"', 'Alerts', 'Analytics', 'Campaigns', 'More', 'id="more-sheet"', 'Settings', 'Audit log'], false);
        // Account menu: change password, recovery codes, log out.
        $res->assertSeeInOrder(['id="account-menu"', 'Timothy', 'timothy@example.com', 'Change password', 'Recovery codes', 'Log out'], false);
    }

    public function test_the_sidebar_remembers_being_collapsed(): void
    {
        $user = $this->user();

        $this->actingAs($user)->get('/alerts')->assertDontSee('<aside id="sidebar" data-collapsed', false)->assertSee('aria-expanded="true"', false);
        $this->actingAs($user)->withUnencryptedCookie(Sidebar::COOKIE, 'collapsed')->get('/alerts')
            ->assertSee('<aside id="sidebar"  data-collapsed', false)->assertSee('aria-expanded="false"', false);
    }

    public function test_placeholder_pages_show_the_empty_state(): void
    {
        $user = $this->user();
        foreach (['/alerts' => 'Alerts', '/analytics' => 'Analytics', '/campaigns' => 'Campaigns', '/settings' => 'Settings'] as $url => $title) {
            $this->actingAs($user)->get($url)->assertOk()->assertSee("<title>$title · Scout</title>", false)->assertSee('Nothing here yet');
        }
    }

    public function test_severity_badges_write_the_name_with_their_own_colours(): void
    {
        foreach (['urgent', 'warning', 'info', 'resolved', 'snoozed'] as $severity) {
            $html = Blade::render('<x-severity-badge :severity="$s" />', ['s' => $severity]);
            $this->assertStringContainsString('>'.ucfirst($severity).'</span>', $html);
            $this->assertStringContainsString("border-severity-$severity/60", $html);
        }
        $css = file_get_contents(resource_path('css/app.css'));
        foreach (['urgent: #e7000b', 'warning: #f2a618', 'info: #0099e0', 'resolved: #1eab53', 'snoozed: #737373'] as $token) {
            $this->assertStringContainsString("--color-severity-$token;", $css);
        }
    }
}
