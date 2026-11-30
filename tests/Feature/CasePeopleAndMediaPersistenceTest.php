<?php

namespace Tests\Feature;

use App\Filament\Resources\CaseResource;
use App\Filament\Resources\CaseResource\Pages\EditCase;
use App\Filament\Resources\CaseResource\Pages\ViewCase;
use App\Models\CaseModel;
use App\Models\Media;
use App\Models\Station;
use App\Models\User;
use App\Services\EvidenceStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CasePeopleAndMediaPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_case_people_and_media_are_saved_with_their_role_and_file_data(): void
    {
        Storage::fake(EvidenceStorage::DISK);

        $user = User::create([
            'force_number' => 'F12345',
            'first_name' => 'Admin',
            'surname' => 'User',
            'email' => 'admin@example.com',
            'phone_number' => '0710000000',
            'role' => 'PHOTOGRAPHER',
            'password' => 'secret123',
            'is_active' => true,
        ]);

        $station = Station::create([
            'name' => 'Johannesburg Central',
            'code' => 'JC',
            'province' => 'Gauteng',
        ]);

        $case = CaseModel::create([
            'scene_reference_number' => 'SR-CASE-001',
            'reference_number' => 'CR-1234',
            'station_id' => $station->id,
            'photographer_id' => $user->id,
            'case_type' => 'Sudden Death',
            'circumstances' => 'Test case',
            'status' => 'OPEN',
            'created_by' => $user->id,
        ]);
        Storage::disk(EvidenceStorage::DISK)->put('case-media/scene-1.jpg', 'photo');
        Storage::disk(EvidenceStorage::DISK)->put('case-media/scene-2.mp4', 'video');

        $this->actingAs($user);

        CaseResource::syncCasePeople($case, [
            [
                'role' => 'informant',
                'first_name' => 'Jane',
                'surname' => 'Doe',
                'id_number' => '9001010001080',
                'gender' => 'FEMALE',
                'phone_number' => '0711111111',
                'address' => '12 Main Road, Harare',
                'notes' => 'Witnessed the incident',
            ],
            [
                'role' => 'accused',
                'first_name' => 'John',
                'surname' => 'Smith',
                'id_number' => '8802020002081',
                'gender' => 'MALE',
                'phone_number' => '0722222222',
                'address' => '32 High Street, Bulawayo',
                'notes' => 'Suspect statement',
            ],
        ]);

        CaseResource::syncCaseMedia($case, [
            [
                'title' => 'Scene photos',
                'file_path' => ['case-media/scene-1.jpg'],
                'file_type' => 'image/jpeg',
                'file_size' => 1234,
                'uploaded_by' => $user->id,
            ],
            [
                'title' => 'Scene video',
                'file_path' => ['case-media/scene-2.mp4'],
                'file_type' => 'video/mp4',
                'file_size' => 4567,
                'uploaded_by' => $user->id,
            ],
        ]);

        $this->assertDatabaseHas('case_person', ['case_id' => $case->id, 'role' => 'informant']);
        $this->assertDatabaseHas('case_person', ['case_id' => $case->id, 'role' => 'accused']);
        $this->assertDatabaseCount('case_person', 2);

        $this->assertSame('12 Main Road, Harare', $case->people()->where('first_name', 'Jane')->first()->address);
        $this->assertSame('32 High Street, Bulawayo', $case->people()->where('first_name', 'John')->first()->address);

        $this->assertDatabaseHas('media', ['case_id' => $case->id, 'title' => 'Scene photos']);
        $this->assertDatabaseHas('media', ['case_id' => $case->id, 'title' => 'Scene video']);
        $this->assertDatabaseCount('media', 2);
        $this->assertDatabaseHas('case_logs', [
            'case_id' => $case->id,
            'action' => 'MEDIA_UPLOADED',
            'description' => 'Media uploaded by Admin User: Scene photos (1 file).',
        ]);
        $this->assertSame(
            ['case-media/scene-1.jpg'],
            Media::query()->where('case_id', $case->id)->where('title', 'Scene photos')->first()->getFilePaths(),
        );
    }

    public function test_photographer_can_save_case_edits_without_refilling_case_details(): void
    {
        Storage::fake(EvidenceStorage::DISK);

        /** @var User $photographer */
        $photographer = User::factory()->create(['role' => 'PHOTOGRAPHER']);
        $station = Station::query()->create(['name' => 'Central Station']);
        $case = CaseModel::query()->create([
            'scene_reference_number' => 'SCENE-EDIT-001',
            'reference_number' => 'CR-EDIT-001',
            'station_id' => $station->id,
            'photographer_id' => $photographer->id,
            'case_type' => 'Murder',
            'status' => 'OPEN',
            'created_by' => $photographer->id,
        ]);
        Storage::disk(EvidenceStorage::DISK)->put('case-media/scene-upload.jpg', 'photo');

        $this->actingAs($photographer);

        Livewire::test(EditCase::class, ['record' => $case->getKey()])
            ->set('data.reference_number', '')
            ->set('data.station_id', null)
            ->set('data.case_type', null)
            ->set('data.status', null)
            ->assertSet('data.reference_number', '')
            ->assertSet('data.station_id', null)
            ->assertSet('data.case_type', null)
            ->assertSet('data.status', null)
            ->call('save', false, false)
            ->assertHasNoFormErrors();

        Livewire::test(EditCase::class, ['record' => $case->getKey()])
            ->callAction('addMedia', [
                'title' => 'Scene photos',
                'file_path' => ['case-media/scene-upload.jpg'],
            ])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('cases', [
            'id' => $case->getKey(),
            'reference_number' => 'CR-EDIT-001',
            'station_id' => $station->id,
            'case_type' => 'Murder',
            'status' => 'OPEN',
        ]);
        $this->assertDatabaseHas('media', [
            'case_id' => $case->getKey(),
            'title' => 'Scene photos',
        ]);
    }

    public function test_photographer_cannot_change_case_status_through_case_edits(): void
    {
        /** @var User $photographer */
        $photographer = User::factory()->create(['role' => 'PHOTOGRAPHER']);
        $station = Station::query()->create(['name' => 'Central Station']);
        $case = CaseModel::query()->create([
            'scene_reference_number' => 'SCENE-STATUS-001',
            'reference_number' => 'CR-STATUS-001',
            'station_id' => $station->id,
            'photographer_id' => $photographer->id,
            'case_type' => 'Murder',
            'status' => 'OPEN',
            'created_by' => $photographer->id,
        ]);

        $this->actingAs($photographer);

        Livewire::test(EditCase::class, ['record' => $case->getKey()])
            ->set('data.status', 'PENDING_REVIEW')
            ->call('save', false, false)
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('cases', [
            'id' => $case->getKey(),
            'status' => 'OPEN',
        ]);
    }

    public function test_assigned_photographer_can_preview_case_media(): void
    {
        Storage::fake(EvidenceStorage::DISK);

        /** @var User $photographer */
        $photographer = User::factory()->create(['role' => 'PHOTOGRAPHER']);
        $station = Station::query()->create(['name' => 'Central Station']);
        $case = CaseModel::query()->create([
            'scene_reference_number' => 'SCENE-PREVIEW-001',
            'reference_number' => 'CR-PREVIEW-001',
            'station_id' => $station->id,
            'photographer_id' => $photographer->id,
            'case_type' => 'Murder',
            'status' => 'OPEN',
            'created_by' => $photographer->id,
        ]);
        Storage::disk(EvidenceStorage::DISK)->put('case-media/preview.jpg', 'photo');
        Storage::disk(EvidenceStorage::DISK)->put('case-media/preview-remaining.jpg', 'photo');

        $this->actingAs($photographer);
        CaseResource::syncCaseMedia($case, [[
            'title' => 'Scene photos',
            'file_path' => ['case-media/preview.jpg', 'case-media/preview-remaining.jpg'],
        ]]);

        $media = Media::query()->where('case_id', $case->getKey())->firstOrFail();
        $media->markFileRemoved('case-media/preview.jpg', (int) $photographer->id, 'Wrong image');
        $previewUrl = route('cases.media.file', [
            'case' => $case->getKey(),
            'media' => $media->getKey(),
            'index' => 1,
        ]);
        $removedPreviewUrl = route('cases.media.file', [
            'case' => $case->getKey(),
            'media' => $media->getKey(),
            'index' => 0,
        ]);

        Livewire::test(ViewCase::class, ['record' => $case->getKey()])
            ->assertSee($previewUrl, false)
            ->assertDontSee($removedPreviewUrl, false)
            ->assertSee('Review uploaded photos and videos')
            ->assertSee('Open full-size preview of Scene photos', false)
            ->assertDontSee('preview.jpg')
            ->assertDontSee('SHA-256');
    }

    public function test_admin_media_removal_options_include_every_uploaded_file(): void
    {
        Storage::fake(EvidenceStorage::DISK);

        /** @var User $admin */
        $admin = User::factory()->create(['role' => 'ADMIN']);
        /** @var User $photographer */
        $photographer = User::factory()->create(['role' => 'PHOTOGRAPHER']);
        $station = Station::query()->create(['name' => 'Central Station']);
        $case = CaseModel::query()->create([
            'scene_reference_number' => 'SCENE-REMOVE-001',
            'reference_number' => 'CR-REMOVE-001',
            'station_id' => $station->id,
            'photographer_id' => $photographer->id,
            'case_type' => 'Murder',
            'status' => 'OPEN',
            'created_by' => $admin->id,
        ]);
        $imageContents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lS8AAAAASUVORK5CYII=');
        Storage::disk(EvidenceStorage::DISK)->put('case-media/scene-front.png', $imageContents);
        Storage::disk(EvidenceStorage::DISK)->put('case-media/scene-side.png', $imageContents);

        $this->actingAs($photographer);
        CaseResource::syncCaseMedia($case, [[
            'title' => 'Scene photos',
            'file_path' => [
                'case-media/scene-front.png',
                'case-media/scene-side.png',
            ],
        ]]);

        $this->actingAs($admin);
        Livewire::test(ViewCase::class, ['record' => $case->getKey()])
            ->assertSee('Manage case');

        $options = (new \ReflectionMethod(ViewCase::class, 'getMediaRemovalOptions'))
            ->invoke(new ViewCase, $case);
        $html = implode('', array_map(fn ($option): string => $option->toHtml(), $options));

        $this->assertCount(2, $options);
        $this->assertStringNotContainsString('scene-front.png', $html);
        $this->assertStringNotContainsString('scene-side.png', $html);
        $this->assertSame(2, substr_count($html, '<img '));
        $this->assertSame(2, substr_count($html, 'case-media-remove-overlay'));
    }
}
