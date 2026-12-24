<?php

namespace App\Filament\Resources\CaseResource\Pages;

use App\Exceptions\EvidenceProtectionException;
use App\Filament\Resources\CaseResource;
use App\Models\CaseModel;
use App\Models\User;
use App\Services\EvidenceStorage;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EditCase extends EditRecord
{
    protected static string $resource = CaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->getAddMediaAction(),
            Action::make('backToCase')
                ->label('Back to Case')
                ->icon('heroicon-o-arrow-left')
                ->url(fn (): string => CaseResource::getUrl('view', ['record' => $this->record]))
                ->color('gray')
                ->outlined(),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()->label('Save Changes'),
            Action::make('backToCase')
                ->label('Back to Case')
                ->icon('heroicon-o-arrow-left')
                ->url(fn (): string => CaseResource::getUrl('view', ['record' => $this->record]))
                ->color('gray')
                ->outlined(),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return DB::transaction(function () use ($record, $data): Model {
                // Whitelist: a photographer can never change assignment, status, scene reference or creator here.
                $attributes = Arr::only($data, [
                    'reference_number', 'station_id', 'case_type', 'circumstances', 'cause_of_death',
                ]);

                $user = Auth::user();
                if ($user instanceof User && $user->isAdmin() && array_key_exists('status', $data)) {
                    $attributes['status'] = $data['status'];
                }

                $record = parent::handleRecordUpdate($record, $attributes);

                if (array_key_exists('people', $data)) {
                    CaseResource::syncCasePeople($record, $data['people'] ?? []);
                }

                return $record;
            });
        } catch (EvidenceProtectionException|AuthorizationException $e) {
            // The transaction has been rolled back, so nothing was partly saved.
            Notification::make()
                ->title('Changes were not saved')
                ->body($e->getMessage())
                ->danger()
                ->send();

            $this->halt();

            throw $e;
        }
    }

    protected function getAddMediaAction(): Action
    {
        return Action::make('addMedia')
            ->label('Add media')
            ->icon('heroicon-o-camera')
            ->color('gray')
            ->outlined()
            ->schema([
                Forms\Components\TextInput::make('title')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('e.g. Scene photos'),
                Forms\Components\FileUpload::make('file_path')
                    ->label('Files to upload')
                    ->disk(EvidenceStorage::DISK)
                    ->directory(EvidenceStorage::DIRECTORY)
                    ->visibility('private')
                    ->acceptedFileTypes(EvidenceStorage::ACCEPTED_TYPES)
                    ->multiple()
                    ->required()
                    ->maxSize(EvidenceStorage::MAX_FILE_SIZE_KB)
                    ->maxFiles(EvidenceStorage::MAX_FILES_PER_UPLOAD)
                    ->maxParallelUploads(3)
                    ->previewable(true)
                    ->removeUploadedFileButtonPosition('center bottom'),
            ])
            ->modalHeading('Add media to this case')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('Upload media')
            ->action(function (CaseModel $record, array $data): void {
                CaseResource::syncCaseMedia($record, [[
                    'title' => $data['title'],
                    'file_path' => $data['file_path'],
                ]]);

                Notification::make()
                    ->title('Media added to the case')
                    ->success()
                    ->send();
            });
    }

    protected function beforeValidate(): void
    {
        foreach (['reference_number', 'station_id', 'case_type', 'status'] as $requiredAttribute) {
            if (blank($this->data[$requiredAttribute] ?? null)) {
                $this->data[$requiredAttribute] = $this->record->getAttribute($requiredAttribute);
            }
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['people'] = $this->record->people->map(fn ($person): array => [
            'id' => $person->getKey(),
            'role' => $person->pivot?->role,
            'first_name' => $person->first_name,
            'surname' => $person->surname,
            'id_number' => $person->id_number,
            'gender' => $person->gender,
            'email' => $person->email,
            'phone_number' => $person->phone_number,
            'address' => $person->address,
            'notes' => $person->pivot?->notes,
        ])->all();

        return $data;
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->record->loadMissing(['people', 'media', 'station', 'photographer']);
    }
}
