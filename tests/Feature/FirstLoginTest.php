<?php

namespace Tests\Feature;

use App\Livewire\Account\Password;
use App\Livewire\Analytics;
use App\Livewire\AuditLog as AuditLogPage;
use App\Livewire\CampaignPage;
use App\Livewire\Campaigns;
use App\Livewire\Overview;
use App\Livewire\Setup\ChangePassword;
use App\Livewire\Setup\RecoveryCodes;
use App\Livewire\Setup\TwoFactor;
use App\Models\AuditLog;
use App\Models\CampaignSetting;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\BuildsAds;
use Tests\TestCase;

/** First login as three steps: own password, authenticator app, recovery codes (App\Support\FirstLogin). */
class FirstLoginTest extends TestCase
{
    use BuildsAds;

    private const TEMP = 'TempPassword1234ABCD';

    private const PAGES = ['/', '/campaigns', '/campaigns/1', '/analytics', '/alerts', '/settings', '/audit-log', '/account/password', '/account/recovery-codes'];

    private function newUser(): User
    {
        return User::factory()->create(['email' => 'timothy@example.com', 'password' => self::TEMP, 'must_change_password' => true]);
    }

    public function test_a_new_user_goes_through_the_three_steps_and_nothing_else_opens_until_done(): void
    {
        $user = $this->newUser();
        $this->wholeCampaign('1');

        // Step 1: every other page leads here, and the later steps aren't open yet.
        foreach ([...self::PAGES, '/setup/two-factor', '/setup/recovery-codes'] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect('/setup/password');
        }
        // A Livewire header on a normal request doesn't get past.
        $this->actingAs($user)->withHeader('X-Livewire', '1')->get('/audit-log')->assertRedirect('/setup/password');
        // Nor does a Livewire action on another screen.
        Livewire::actingAs($user)->test(Password::class)
            ->set('current_password', self::TEMP)->set('password', 'my-own-password-123')->set('password_confirmation', 'my-own-password-123')
            ->call('changePassword')->assertRedirect('/setup/password');
        $this->assertTrue($user->fresh()->must_change_password);

        $this->actingAs($user)->get('/setup/password')->assertOk()->assertSee('Step 1 of 3')->assertSee('Choose your own password')
            ->assertSee('Log out')->assertDontSee('Audit log');

        Livewire::actingAs($user)->test(ChangePassword::class)
            ->set('current_password', 'wrong-password-123')->set('password', 'my-own-password-123')->set('password_confirmation', 'my-own-password-123')
            ->call('save')->assertHasErrors('current_password')
            ->set('current_password', self::TEMP)->set('password', 'short')->set('password_confirmation', 'short')
            ->call('save')->assertHasErrors('password')
            ->set('current_password', self::TEMP)->set('password', 'my-own-password-123')->set('password_confirmation', 'my-own-password-123')
            ->call('save')->assertHasNoErrors()->assertRedirect('/setup/two-factor')
            ->assertSet('current_password', '')->assertSet('password', '');
        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('my-own-password-123', $user->password));
        $this->assertTrue(AuditLog::where('action', 'password_changed')->exists());

        // Step 2.
        foreach ([...self::PAGES, '/setup/password', '/setup/recovery-codes'] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect('/setup/two-factor');
        }
        $this->actingAs($user)->withSession(['setup.changed_password' => true])->get('/setup/two-factor')->assertOk()
            ->assertSee('Step 2 of 3')->assertSee('<svg', false)->assertSee('Copy key')
            ->assertSee(trim(chunk_split(decrypt($user->fresh()->two_factor_secret), 4, ' ')));
        $secret = decrypt($user->fresh()->two_factor_secret);
        // Coming back keeps the same key, so a code already scanned still works.
        $this->actingAs($user)->get('/setup/two-factor')->assertOk();
        $this->assertSame($secret, decrypt($user->fresh()->two_factor_secret));

        $c = Livewire::actingAs($user->fresh())->test(TwoFactor::class)->set('code', '000000')->call('confirm')->assertHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $c->set('code', (new Google2FA)->getCurrentOtp($secret))->call('confirm')->assertHasNoErrors()->assertRedirect('/setup/recovery-codes');
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->assertTrue(AuditLog::where('action', 'two_factor_enabled')->exists());

        // Step 3: the codes, shown until the box is ticked.
        $user->refresh();
        foreach ([...self::PAGES, '/setup/password', '/setup/two-factor'] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect('/setup/recovery-codes');
        }
        Livewire::actingAs($user)->test(AuditLogPage::class)->set('action', 'login')->assertRedirect('/setup/recovery-codes');
        $page = $this->actingAs($user)->get('/setup/recovery-codes')->assertOk()->assertSee('Step 3 of 3')->assertSee('Copy codes');
        foreach ($user->recoveryCodes() as $code) {
            $page->assertSee($code);
        }
        Livewire::actingAs($user)->test(RecoveryCodes::class)->call('finish')->assertHasErrors('saved')
            ->set('saved', true)->call('finish')->assertHasNoErrors()->assertRedirect('/');
        $this->assertNotNull($user->fresh()->recovery_codes_saved_at);
        $this->assertTrue(AuditLog::where('action', 'recovery_codes_saved')->exists());

        // Done: the app opens, the step pages close, and the codes aren't shown on step 3 any more.
        $user->refresh();
        foreach (array_slice(self::PAGES, 1) as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
        foreach (['/setup/password', '/setup/two-factor', '/setup/recovery-codes'] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect('/');
        }
    }

    public function test_the_steps_block_the_dashboards_actions_and_show_none_of_its_figures(): void
    {
        $this->wholeCampaign('1', ['name' => 'Secret campaign']);
        $user = $this->newUser();
        $actions = [
            [Overview::class, [], fn ($t) => $t->call('$refresh')],
            [Campaigns::class, [], fn ($t) => $t->call('showAll')],
            [Campaigns::class, [], fn ($t) => $t->set('status', 'all')],
            [Analytics::class, [], fn ($t) => $t->set('period', '3months')],
            [CampaignPage::class, ['campaign' => '1'], fn ($t) => $t->call('toggleAd', '111')],
            [CampaignPage::class, ['campaign' => '1'], fn ($t) => $t->call('toggleAlwaysOn')],
        ];
        foreach ($actions as [$page, $params, $act]) {
            $response = $act(Livewire::actingAs($user)->test($page, $params))->assertRedirect('/setup/password');
            $this->assertStringNotContainsString('Secret campaign', json_encode($response->effects));
        }
        $this->assertNull(CampaignSetting::find('1'));
        $this->assertFalse(AuditLog::where('action', 'campaign_always_on')->exists());
    }

    public function test_logging_out_always_works_during_the_steps(): void
    {
        $user = $this->newUser();

        $this->actingAs($user)->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_the_whole_first_login_through_the_login_form(): void
    {
        $this->newUser();

        $this->post('/login', ['email' => 'timothy@example.com', 'password' => self::TEMP])->assertRedirect('/');
        $this->get('/')->assertRedirect('/setup/password');
    }
}
