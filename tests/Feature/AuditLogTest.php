<?php

namespace Tests\Feature;

use App\Livewire\AuditLog as AuditLogPage;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

/** The write-once audit log and its page. */
class AuditLogTest extends TestCase
{
    public function test_entries_cannot_be_changed_or_deleted_through_the_app(): void
    {
        AuditLog::record('login_failed', ['email' => 'a@example.com'], null);
        $entry = AuditLog::sole();

        $attempts = [
            fn () => $entry->update(['action' => 'login']),
            fn () => $entry->forceFill(['action' => 'login'])->save(),
            fn () => $entry->delete(),
            fn () => AuditLog::query()->update(['action' => 'login']),
            fn () => AuditLog::where('id', $entry->id)->delete(),
            fn () => AuditLog::query()->forceDelete(),
            fn () => AuditLog::query()->increment('id'),
            fn () => AuditLog::query()->truncate(),
            fn () => AuditLog::destroy($entry->id),
            fn () => AuditLog::query()->upsert([['id' => $entry->id, 'action' => 'x']], ['id']),
        ];
        foreach ($attempts as $i => $attempt) {
            try {
                $attempt();
                $this->fail("Attempt $i changed the audit log.");
            } catch (LogicException) {
                // expected
            }
        }
        $this->assertSame(1, DB::table('audit_logs')->count());
        $this->assertSame('login_failed', DB::table('audit_logs')->value('action'));
    }

    public function test_logins_logouts_and_failures_are_recorded_with_who_when_and_where(): void
    {
        $user = $this->user();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/login', ['email' => $user->email, 'password' => 'wrong password']);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/two-factor-challenge', ['code' => '000000']);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->post('/two-factor-challenge', ['code' => $this->otp()]);
        $this->post('/logout');

        $this->assertSame(['login_failed', 'two_factor_failed', 'login', 'logout'], AuditLog::orderBy('id')->pluck('action')->all());
        $login = AuditLog::where('action', 'login')->sole();
        $this->assertSame([$user->id, 'Timothy', '203.0.113.9'], [$login->user_id, $login->user_name, $login->ip]);
        $this->assertNull(AuditLog::where('action', 'login_failed')->sole()->user_id);
    }

    public function test_the_page_lists_entries_newest_first_with_a_filter(): void
    {
        $user = $this->user();
        AuditLog::record('login', [], $user);
        $this->travel(1)->minutes();
        AuditLog::record('recovery_codes_viewed', [], $user);
        $this->travel(1)->minutes();
        AuditLog::record('user_created', ['email' => 'new@example.com'], null);

        $this->actingAs($user)->get('/audit-log')->assertOk()
            ->assertSeeInOrder(['When', 'Who', 'What', 'Details', 'IP'])
            ->assertSeeInOrder(['User created (command)', 'Recovery codes viewed', 'Logged in'])
            ->assertSee('new@example.com')->assertSee("Entries can't be edited or deleted", false);

        Livewire::actingAs($user)->test(AuditLogPage::class)->set('action', 'login')
            ->assertSee('Logged in')->assertDontSee('new@example.com');
    }

    public function test_the_page_has_fifty_entries_a_page(): void
    {
        $user = $this->user();
        for ($i = 1; $i <= 51; $i++) {
            AuditLog::record('user_created', ['email' => "u{$i}@example.com"], null);
        }

        $this->actingAs($user)->get('/audit-log')->assertSee('u51@example.com')->assertSee('u2@example.com')
            ->assertDontSee('u1@example.com<', false)->assertSee('Page 1 of 2');
    }
}
