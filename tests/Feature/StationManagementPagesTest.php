<?php

namespace Tests\Feature;

use App\Models\Station;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StationManagementPagesTest extends TestCase
{
    use RefreshDatabase;

    private function makeMfaEnabledAdmin(): User
    {
        $admin = User::factory()->createOne(['role' => 'ADMIN']);
        $admin->saveAppAuthenticationSecret('test-only-totp-secret');

        return $admin;
    }

    public function test_station_view_includes_edit_and_delete_actions(): void
    {
        $admin = $this->makeMfaEnabledAdmin();
        $station = Station::create(['name' => 'Central Station']);

        $this->actingAs($admin)
            ->get("/stations/{$station->getKey()}")
            ->assertOk()
            ->assertSee('Central Station')
            ->assertSee('Station Information')
            ->assertSee('Station Name')
            ->assertSee('Record Details')
            ->assertSee('Edit')
            ->assertSee('Delete');
    }

    public function test_station_and_user_edit_pages_have_a_single_cancel_button(): void
    {
        $admin = $this->makeMfaEnabledAdmin();
        $station = Station::create(['name' => 'Central Station']);
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->get("/stations/{$station->getKey()}/edit")
            ->assertOk()
            ->assertSee('Cancel')
            ->assertDontSee('Back to Stations');

        $this->get("/users/{$user->getKey()}/edit")
            ->assertOk()
            ->assertSee('Cancel')
            ->assertDontSee('Back to Users');
    }

    public function test_station_list_only_offers_edit_and_edit_page_offers_delete_when_allowed(): void
    {
        $admin = $this->makeMfaEnabledAdmin();
        $station = Station::create(['name' => 'Central Station']);

        $this->actingAs($admin)
            ->get('/stations')
            ->assertOk()
            ->assertSee('Edit')
            ->assertDontSee('View')
            ->assertDontSee('Delete');

        $this->get("/stations/{$station->getKey()}/edit")
            ->assertOk()
            ->assertSee('Delete');
    }

    public function test_station_and_user_create_actions_are_in_the_table_toolbar(): void
    {
        $admin = $this->makeMfaEnabledAdmin();

        $this->actingAs($admin)
            ->get('/stations')
            ->assertOk()
            ->assertSee('New Station')
            ->assertSee('Search');

        $this->get('/users')
            ->assertOk()
            ->assertSee('New User')
            ->assertSee('Search');
    }
}
