<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class LoginRememberMeTest extends TestCase
{
    use RefreshDatabase;

    public function test_remember_me_persists_the_authenticated_users_remember_token(): void
    {
        $user = User::factory()->create();

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'password')
            ->set('data.remember', true)
            ->call('authenticate')
            ->assertRedirect();

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotEmpty($user->fresh()->remember_token);
    }

    public function test_successful_login_rehashes_legacy_bcrypt_passwords_with_argon2id(): void
    {
        $user = User::factory()->create();
        $legacyHash = password_hash('password', PASSWORD_BCRYPT, ['cost' => 4]);

        DB::table('users')
            ->where('id', $user->getKey())
            ->update(['password' => $legacyHash]);

        Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', 'password')
            ->call('authenticate')
            ->assertRedirect();

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('argon2id', password_get_info($user->fresh()->password)['algoName']);
    }
}
