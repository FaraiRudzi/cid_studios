<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_added_to_responses(): void
    {
        $this->get('/up')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'geolocation=(), microphone=()');
    }

    public function test_hsts_is_enabled_for_https_production_deployments(): void
    {
        config([
            'app.env' => 'production',
            'app.url' => 'https://studio.example.com',
        ]);

        $this->get('/up')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_password_policy_and_argon2id_hashing_are_enforced(): void
    {
        $this->assertTrue(Validator::make(
            ['password' => 'SecurePassphrase2026!'],
            ['password' => Password::defaults()],
        )->passes());

        $this->assertFalse(Validator::make(
            ['password' => 'short'],
            ['password' => Password::defaults()],
        )->passes());

        $hash = Hash::make('SecurePassphrase2026!');

        $this->assertSame('argon2id', password_get_info($hash)['algoName']);
    }

    public function test_user_emails_are_normalized_and_mfa_secrets_are_encrypted(): void
    {
        $user = User::factory()->create(['email' => 'Admin@Example.com']);

        $user->saveAppAuthenticationSecret('totp-secret');
        $user->saveAppAuthenticationRecoveryCodes(['hashed-recovery-code']);
        $user->refresh();

        $this->assertSame('admin@example.com', $user->email);
        $this->assertSame('totp-secret', $user->getAppAuthenticationSecret());
        $this->assertSame(['hashed-recovery-code'], $user->getAppAuthenticationRecoveryCodes());
        $this->assertNotSame('totp-secret', DB::table('users')
            ->where('id', $user->id)
            ->value('app_authentication_secret'));
        $this->assertNotSame(json_encode(['hashed-recovery-code']), DB::table('users')
            ->where('id', $user->id)
            ->value('app_authentication_recovery_codes'));
    }
}
