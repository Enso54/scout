<?php

namespace Tests\Feature;

use App\Livewire\Account\Password;
use App\Livewire\Account\RecoveryCodes;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** Account menu: change password, recovery codes (viewed or regenerated only after the password). */
class AccountTest extends TestCase
{
    public function test_change_password_logs_out_other_devices_and_is_recorded(): void
    {
        $user = $this->user();
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'ip_address' => '127.0.0.1', 'user_agent' => 't', 'payload' => '', 'last_activity' => time()]);

        Livewire::actingAs($user)->test(Password::class)
            ->set('current_password', 'wrong password here')->set('password', 'a-brand-new-password')->set('password_confirmation', 'a-brand-new-password')
            ->call('changePassword')->assertHasErrors('current_password')->assertSet('password', '')
            ->set('current_password', self::PASSWORD)->set('password', 'a-brand-new-password')->set('password_confirmation', 'a-brand-new-password')
            ->call('changePassword')->assertHasNoErrors()->assertSee('Password changed. Other devices have been logged out.');

        $this->assertTrue(Hash::check('a-brand-new-password', $user->fresh()->password));
        $this->assertFalse(DB::table('sessions')->where('id', 'other-device')->exists());
        $this->assertTrue(AuditLog::where('action', 'password_changed')->where('user_id', $user->id)->exists());
    }

    public function test_recovery_codes_show_only_after_the_password(): void
    {
        $user = $this->user();

        $this->actingAs($user)->get('/account/recovery-codes')->assertOk()->assertDontSee(self::RECOVERY[0])->assertSee('Your password');
        Livewire::actingAs($user)->test(RecoveryCodes::class)
            ->call('show')->assertHasErrors('confirmPassword')->assertDontSee(self::RECOVERY[0])
            ->set('confirmPassword', 'wrong password here')->call('show')->assertHasErrors('confirmPassword')->assertDontSee(self::RECOVERY[0])
            ->set('confirmPassword', self::PASSWORD)->call('show')->assertHasNoErrors()->assertSee(self::RECOVERY[0])->assertSee(self::RECOVERY[1])
            ->assertSet('confirmPassword', '')
            ->call('hide')->assertDontSee(self::RECOVERY[0]);
        $this->assertSame(1, AuditLog::where('action', 'recovery_codes_viewed')->count());
        // Viewing changes nothing.
        $this->assertSame(self::RECOVERY, $user->fresh()->recoveryCodes());
    }

    public function test_regenerating_needs_the_password_and_replaces_the_codes(): void
    {
        $user = $this->user();

        Livewire::actingAs($user)->test(RecoveryCodes::class)->call('regenerate')->assertHasErrors('confirmPassword');
        $this->assertSame(self::RECOVERY, $user->fresh()->recoveryCodes());

        $c = Livewire::actingAs($user)->test(RecoveryCodes::class)->set('confirmPassword', self::PASSWORD)->call('regenerate')->assertHasNoErrors();
        $codes = $user->fresh()->recoveryCodes();
        $this->assertCount(8, $codes);
        $this->assertNotContains(self::RECOVERY[0], $codes);
        $c->assertSee($codes[0])->assertSee('The old ones no longer work.');
        $this->assertSame(1, AuditLog::where('action', 'recovery_codes_regenerated')->count());
    }

    public function test_the_codes_hide_again_after_ten_minutes(): void
    {
        $user = $this->user();
        $c = Livewire::actingAs($user)->test(RecoveryCodes::class)->set('confirmPassword', self::PASSWORD)->call('show')->assertSee(self::RECOVERY[0]);

        $this->travel(11)->minutes();
        $c->call('$refresh')->assertDontSee(self::RECOVERY[0]);
    }

    public function test_password_tries_are_limited(): void
    {
        $user = $this->user();
        $c = Livewire::actingAs($user)->test(RecoveryCodes::class);
        for ($i = 0; $i < 5; $i++) {
            $c->set('confirmPassword', 'wrong password here')->call('show');
        }
        $c->set('confirmPassword', self::PASSWORD)->call('show')->assertHasErrors('confirmPassword')->assertSee('Too many tries')->assertDontSee(self::RECOVERY[0]);
    }
}
