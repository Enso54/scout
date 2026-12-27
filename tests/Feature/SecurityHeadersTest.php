<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Tests\TestCase;

/** Security headers (copied from Suvadi) and Cloudflare as the only trusted proxy. */
class SecurityHeadersTest extends TestCase
{
    public function test_pages_send_the_security_headers(): void
    {
        $user = $this->user();
        foreach ([$this->get('/login'), $this->actingAs($user)->get('/alerts')] as $res) {
            $res->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'same-origin')
                ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
                ->assertHeaderMissing('Strict-Transport-Security');
            $csp = $res->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("default-src 'self'", $csp);
            $this->assertStringContainsString("frame-ancestors 'none'", $csp);
            $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+'/", $csp);
            $this->assertStringNotContainsString('localhost:5174', $csp); // the Vite dev server: devbox only
        }
    }

    public function test_https_adds_strict_transport_security(): void
    {
        $this->get('https://scout.vanchilingam.com/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_only_cloudflare_may_give_the_visitor_address(): void
    {
        $user = $this->user();
        // From a Cloudflare address: the visitor's address in X-Forwarded-For is used (rate limits, audit log).
        $this->withServerVariables(['REMOTE_ADDR' => '172.64.0.10'])->withHeader('X-Forwarded-For', '198.51.100.20')
            ->post('/login', ['email' => $user->email, 'password' => 'wrong password']);
        // From anywhere else, the header is ignored.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.30'])->withHeader('X-Forwarded-For', '198.51.100.21')
            ->post('/login', ['email' => $user->email, 'password' => 'wrong password']);

        $this->assertSame(['198.51.100.20', '203.0.113.30'], AuditLog::orderBy('id')->pluck('ip')->all());
    }
}
