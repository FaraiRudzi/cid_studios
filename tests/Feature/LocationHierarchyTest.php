<?php

namespace Tests\Feature;

use App\Filament\Resources\Districts\DistrictResource;
use App\Filament\Resources\Districts\Pages\CreateDistrict;
use App\Filament\Resources\Provinces\Pages\CreateProvince;
use App\Filament\Resources\Provinces\ProvinceResource;
use App\Filament\Resources\StationResource\Pages\CreateStation;
use App\Filament\Resources\StationResource\Pages\EditStation;
use App\Models\District;
use App\Models\Province;
use App\Models\Station;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LocationHierarchyTest extends TestCase
{
    use RefreshDatabase;

    private function makeMfaEnabledAdmin(): User
    {
        $admin = User::factory()->createOne(['role' => 'ADMIN']);
        $admin->saveAppAuthenticationSecret('test-only-totp-secret');

        return $admin;
    }

    public function test_panel_redirects_users_who_have_not_set_up_mfa(): void
    {
        $admin = User::factory()->createOne(['role' => 'ADMIN']);

        $this->actingAs($admin)
            ->get('/stations')
            ->assertRedirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
    }

    public function test_admin_can_create_provinces_and_districts_and_sidebar_order_is_hierarchical(): void
    {
        $admin = $this->makeMfaEnabledAdmin();

        $this->actingAs($admin)
            ->get('/provinces')
            ->assertOk()
            ->assertSee('Provinces')
            ->assertSee('New Province');

        $this->get('/districts')
            ->assertOk()
            ->assertSee('Districts')
            ->assertSee('New District');

        $this->get('/stations')
            ->assertOk()
            ->assertSee('Stations')
            ->assertSee('New Station')
            ->assertSeeInOrder(['Provinces', 'Districts', 'Stations']);

        $provinceCreation = Livewire::test(CreateProvince::class);

        $this->assertFalse($provinceCreation->instance()->canCreateAnother());

        $provinceCreation
            ->fillForm(['name' => 'Mashonaland East'])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(ProvinceResource::getUrl('index'));

        $province = Province::query()->where('name', 'Mashonaland East')->firstOrFail();

        $districtCreation = Livewire::test(CreateDistrict::class);

        $this->assertFalse($districtCreation->instance()->canCreateAnother());

        $districtCreation
            ->fillForm([
                'name' => 'Marondera',
                'province_id' => $province->getKey(),
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(DistrictResource::getUrl('index'));

        $this->assertDatabaseHas('districts', [
            'name' => 'Marondera',
            'province_id' => $province->getKey(),
        ]);
    }

    public function test_station_district_options_are_filtered_by_selected_province(): void
    {
        $admin = $this->makeMfaEnabledAdmin();
        $province = Province::create(['name' => 'Mashonaland East']);
        $otherProvince = Province::create(['name' => 'Manicaland']);
        $district = District::create([
            'name' => 'Marondera',
            'province_id' => $province->getKey(),
        ]);
        District::create([
            'name' => 'Mutare',
            'province_id' => $otherProvince->getKey(),
        ]);

        $this->actingAs($admin);

        Livewire::test(CreateStation::class)
            ->fillForm(['province_id' => $province->getKey()])
            ->assertFormFieldExists(
                'district_id',
                fn (Select $field): bool => $field->getOptions() === [
                    $district->getKey() => 'Marondera',
                ],
            );
    }

    public function test_station_creation_saves_code_and_district_and_shows_its_province(): void
    {
        $admin = $this->makeMfaEnabledAdmin();
        $province = Province::create(['name' => 'Mashonaland East']);
        $district = District::create([
            'name' => 'Marondera',
            'province_id' => $province->getKey(),
        ]);

        $this->actingAs($admin)
            ->get('/stations/create')
            ->assertOk()
            ->assertSee('Station Code')
            ->assertSee('Province')
            ->assertSee('District');

        Livewire::test(CreateStation::class)
            ->fillForm([
                'name' => 'Central Station',
                'code' => 'CEN-01',
                'province_id' => $province->getKey(),
                'district_id' => $district->getKey(),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $station = Station::query()->where('code', 'CEN-01')->firstOrFail();

        $this->assertSame($district->getKey(), $station->district_id);
        $this->get('/stations')
            ->assertOk()
            ->assertSee('CEN-01')
            ->assertSee('Marondera')
            ->assertSee('Mashonaland East');

        $this->get("/stations/{$station->getKey()}")
            ->assertOk()
            ->assertSee('Station Code')
            ->assertSee('CEN-01')
            ->assertSee('Marondera')
            ->assertSee('Mashonaland East');

        Livewire::test(EditStation::class, ['record' => $station->getKey()])
            ->assertFormSet([
                'province_id' => $province->getKey(),
                'district_id' => $district->getKey(),
            ]);
    }

    public function test_station_district_must_belong_to_the_selected_province(): void
    {
        $admin = $this->makeMfaEnabledAdmin();
        $province = Province::create(['name' => 'Mashonaland East']);
        $otherProvince = Province::create(['name' => 'Manicaland']);
        $otherDistrict = District::create([
            'name' => 'Mutare',
            'province_id' => $otherProvince->getKey(),
        ]);

        $this->actingAs($admin);

        Livewire::test(CreateStation::class)
            ->fillForm([
                'name' => 'Invalid Station',
                'code' => 'INV-01',
                'province_id' => $province->getKey(),
                'district_id' => $otherDistrict->getKey(),
            ])
            ->call('create')
            ->assertHasFormErrors(['district_id']);

        $this->assertDatabaseMissing('stations', ['code' => 'INV-01']);
    }
}
