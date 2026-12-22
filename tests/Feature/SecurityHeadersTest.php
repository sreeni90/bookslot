<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Outbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_deny_framing_and_sniffing(): void
    {
        $this->get('/')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_signed_in_pages_are_not_cached(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/profile');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_booking_errors_have_security_headers_and_are_not_cached(): void
    {
        $response = $this->get('/book/missing')->assertNotFound()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString("object-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_production_redirects_plain_http_and_sets_hsts_on_https(): void
    {
        $this->app->instance('env', 'production');
        config(['app.url' => 'https://bookings.example.org']);
        $this->get('http://bookings.example.org/')->assertStatus(308)->assertRedirect('https://bookings.example.org/');
        $this->post('http://bookings.example.org/login')->assertForbidden();
        $this->get('https://bookings.example.org/')->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_signed_in_session_with_an_old_password_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/profile')->assertOk();
        $this->withSession(['password_hash_web' => 'previous-password-hash'])->get('/profile')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_unconfigured_mail_stays_pending_without_writing_the_message(): void
    {
        config(['mail.default' => 'unconfigured']);
        $delivery = Outbox::record(null, 'test:mail', 'owner@example.org', 'smtp_test');

        $this->assertSame('pending', Outbox::attempt($delivery));
        $this->assertSame(1, $delivery->fresh()->tries);
    }

    public function test_state_changes_are_not_accepted_on_get(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/logout')->assertStatus(405);
        $this->assertAuthenticatedAs($user);
    }
}
