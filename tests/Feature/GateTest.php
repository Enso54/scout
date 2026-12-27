<?php

namespace Tests\Feature;

use App\Livewire;
use App\Models\CampaignSetting;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route as Router;
use Livewire\Livewire as LivewireTest;
use Tests\BuildsAds;
use Tests\TestCase;

/** Every page and Livewire action checks the use-scout Gate, so roles can be added later. */
class GateTest extends TestCase
{
    use BuildsAds;

    private const PAGES = ['/', '/campaigns', '/campaigns/1', '/campaigns/2', '/analytics', '/alerts', '/settings', '/audit-log', '/account/password', '/account/recovery-codes'];

    public function test_every_logged_in_route_has_the_gate(): void
    {
        $open = ['login', 'login.store', 'logout', 'two-factor.login', 'two-factor.login.store'];
        $routes = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('auth', $r->gatherMiddleware(), true));
        $this->assertGreaterThanOrEqual(11, $routes->count());
        foreach (['home', 'campaigns', 'campaigns.show', 'analytics'] as $name) {
            $this->assertTrue($routes->contains(fn (Route $r) => $r->getName() === $name), "$name needs a login");
        }
        foreach ($routes as $route) {
            if (in_array($route->getName(), $open, true)) {
                continue;
            }
            $this->assertContains('can:use-scout', $route->gatherMiddleware(), $route->uri().' has no use-scout Gate');
        }
    }

    public function test_every_page_is_refused_without_the_gate(): void
    {
        $user = $this->user();
        $this->wholeCampaign('1');
        $this->googleCampaign('2');
        foreach (self::PAGES as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }

        Gate::define('use-scout', fn () => false);
        foreach (self::PAGES as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    }

    public function test_every_component_checks_the_gate_in_render_and_in_its_actions(): void
    {
        $user = $this->user();
        $allowed = true;
        Gate::define('use-scout', function () use (&$allowed) {
            return $allowed;
        });

        $this->wholeCampaign('1');
        $this->googleCampaign('2');
        $page = ['campaign' => '1'];
        // Each screen refuses to render without the Gate.
        foreach ([Livewire\Overview::class, Livewire\Alerts::class, Livewire\Analytics::class, Livewire\Campaigns::class, Livewire\Settings::class,
            Livewire\AuditLog::class, Livewire\Account\Password::class, Livewire\Account\RecoveryCodes::class] as $class) {
            $allowed = true;
            LivewireTest::actingAs($user)->test($class)->assertOk();
            $allowed = false;
            LivewireTest::actingAs($user)->test($class)->assertForbidden();
        }

        $allowed = false;
        LivewireTest::actingAs($user)->test(Livewire\CampaignPage::class, $page)->assertForbidden();

        // Each action, on a screen opened while allowed, is refused once the Gate closes (a role changed).
        $actions = [
            [Livewire\Campaigns::class, fn ($t) => $t->set('range', 'today')],
            [Livewire\Overview::class, fn ($t) => $t->call('$refresh')],
            [Livewire\Campaigns::class, fn ($t) => $t->set('status', 'all')],
            [Livewire\Campaigns::class, fn ($t) => $t->set('objective', 'leads')],
            [Livewire\Campaigns::class, fn ($t) => $t->set('platform', 'google')],
            [Livewire\Campaigns::class, fn ($t) => $t->call('showAll')],
            [Livewire\Analytics::class, fn ($t) => $t->set('period', '3months')],
            [Livewire\CampaignPage::class, fn ($t) => $t->call('toggleAd', '111'), $page],
            [Livewire\CampaignPage::class, fn ($t) => $t->call('toggleAlwaysOn'), $page],
            [Livewire\CampaignPage::class, fn ($t) => $t->call('toggleAlwaysOn'), ['campaign' => '2']],
            [Livewire\AuditLog::class, fn ($t) => $t->set('action', 'login')],
            [Livewire\Account\Password::class, fn ($t) => $t->call('changePassword')],
            [Livewire\Account\RecoveryCodes::class, fn ($t) => $t->call('show')],
            [Livewire\Account\RecoveryCodes::class, fn ($t) => $t->call('regenerate')],
            [Livewire\Account\RecoveryCodes::class, fn ($t) => $t->call('hide')],
        ];
        foreach ($actions as $action) {
            [$class, $act] = $action;
            $allowed = true;
            $test = LivewireTest::actingAs($user)->test($class, $action[2] ?? []);
            $allowed = false;
            $act($test)->assertForbidden();
        }
        $this->assertSame(0, CampaignSetting::whereKey(['1', '2'])->count());
    }

    public function test_the_setup_steps_check_the_gate_too(): void
    {
        $user = $this->user(['must_change_password' => true]);
        Gate::define('use-scout', fn () => false);

        $this->actingAs($user)->get('/setup/password')->assertForbidden();
        LivewireTest::actingAs($user)->test(Livewire\Setup\ChangePassword::class)->assertForbidden();
    }
}
