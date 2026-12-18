<?php

namespace Tests\Feature;

use App\Filament\Widgets\CaseCreationTrendChart;
use App\Filament\Widgets\CaseStatusChart;
use App\Filament\Widgets\PhotographerAllocatedCases;
use App\Filament\Widgets\PhotographerStatsOverview;
use App\Models\CaseModel;
use App\Models\Station;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardChartsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_registers_case_status_and_creation_charts(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'ADMIN']);
        $admin->saveAppAuthenticationSecret('test-only-totp-secret');

        $this->actingAs($admin)
            ->get('/')
            ->assertOk();

        $this->assertContains(CaseStatusChart::class, Filament::getWidgets());
        $this->assertContains(CaseCreationTrendChart::class, Filament::getWidgets());
        $this->assertContains(PhotographerAllocatedCases::class, Filament::getWidgets());
        $this->assertSame(1, PhotographerStatsOverview::getSort());
        $this->assertSame(2, CaseStatusChart::getSort());
        $this->assertSame(3, CaseCreationTrendChart::getSort());
        $this->assertSame(4, PhotographerAllocatedCases::getSort());
    }

    public function test_photographer_dashboard_only_lists_cases_allocated_to_them(): void
    {
        /** @var User $photographer */
        $photographer = User::factory()->create([
            'role' => 'PHOTOGRAPHER',
            'first_name' => 'Camera',
            'surname' => 'Operator',
            'email' => 'camera@example.test',
        ]);
        $photographer->saveAppAuthenticationSecret('test-only-totp-secret');
        /** @var User $otherPhotographer */
        $otherPhotographer = User::factory()->create(['role' => 'PHOTOGRAPHER']);
        $otherPhotographer->saveAppAuthenticationSecret('test-only-totp-secret');
        $station = Station::query()->create(['name' => 'Central Station']);

        $allocatedCase = CaseModel::query()->create([
            'scene_reference_number' => 'SCENE-ALLOCATED-001',
            'reference_number' => 'CR-001',
            'station_id' => $station->id,
            'photographer_id' => $photographer->id,
            'case_type' => 'Murder',
            'status' => 'OPEN',
            'created_by' => $photographer->id,
        ]);

        CaseModel::query()->create([
            'scene_reference_number' => 'SCENE-OTHER-001',
            'reference_number' => 'CR-002',
            'station_id' => $station->id,
            'photographer_id' => $otherPhotographer->id,
            'case_type' => 'Sudden Death',
            'status' => 'OPEN',
            'created_by' => $otherPhotographer->id,
        ]);

        $response = $this->actingAs($photographer)
            ->get('/')
            ->assertOk()
            ->assertSee($allocatedCase->scene_reference_number)
            ->assertDontSee('SCENE-OTHER-001');

        $response
            ->assertDontSee('Cases by Status')
            ->assertDontSee('Cases Created')
            ->assertSee('Camera Operator')
            ->assertDontSee('camera@example.test');
    }
}
