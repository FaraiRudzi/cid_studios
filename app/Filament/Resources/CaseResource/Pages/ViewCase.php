<?php

namespace App\Filament\Resources\CaseResource\Pages;

use App\Exceptions\EvidenceProtectionException;
use App\Filament\Resources\CaseResource;
use App\Models\CaseLog;
use App\Models\CaseModel;
use App\Models\Media;
use App\Models\User;
use App\Services\EvidenceStorage;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

class ViewCase extends ViewRecord
{
    protected static string $resource = CaseResource::class;

    private const MAX_EXHIBIT_PHOTOS = 20;

    private const MAX_EXHIBIT_SIZE_BYTES = 52428800;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->record->loadMissing(['people', 'media', 'station', 'photographer']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back_to_cases')
                ->label('Back to Cases')
                ->icon('heroicon-o-arrow-left')
                ->url(CaseResource::getUrl('index'))
                ->color('gray')
                ->outlined(),

            EditAction::make()
                ->visible(fn (CaseModel $record) => CaseResource::canEdit($record)),

            ActionGroup::make([
                Action::make('reassign')
                    ->label('Reassign photographer')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn (): bool => $this->authenticatedUser()?->isAdmin() ?? false)
                    ->form([
                        Forms\Components\Select::make('photographer_id')
                            ->label('Select Photographer')
                            ->options(fn (): array => User::query()
                                ->where('role', 'PHOTOGRAPHER')
                                ->where('is_active', true)
                                ->get()
                                ->pluck('name', 'id')
                                ->all())
                            ->exists(
                                table: 'users',
                                column: 'id',
                                modifyRuleUsing: fn (Exists $rule): Exists => $rule
                                    ->where('role', 'PHOTOGRAPHER')
                                    ->where('is_active', true),
                            )
                            ->searchable()
                            ->preload()
                            ->native(false)
                            ->placeholder('Choose a photographer')
                            ->required(),
                        Forms\Components\Textarea::make('reason')
                            ->label('Reason for reassignment')
                            ->required()
                            ->maxLength(1000),
                    ])
                    ->modalHeading('Reassign photographer')
                    ->modalWidth(Width::Large)
                    ->action(function (CaseModel $record, array $data): void {
                        $this->applyAdminChange(
                            $record,
                            ['photographer_id' => (int) $data['photographer_id']],
                            (string) $data['reason'],
                            'Case reassigned',
                        );
                    }),
                Action::make('change_status')
                    ->label('Change status')
                    ->icon('heroicon-o-flag')
                    ->visible(fn (): bool => $this->authenticatedUser()?->isAdmin() ?? false)
                    ->form([
                        Forms\Components\Select::make('status')
                            ->options([
                                'OPEN' => 'OPEN',
                                'PENDING_REVIEW' => 'PENDING_REVIEW',
                                'CLOSED' => 'CLOSED',
                                'ARCHIVED' => 'ARCHIVED',
                            ])
                            ->rule('in:OPEN,PENDING_REVIEW,CLOSED,ARCHIVED')
                            ->required(),
                        Forms\Components\Textarea::make('reason')
                            ->label('Reason')
                            ->required()
                            ->maxLength(1000),
                    ])
                    ->modalHeading('Change case status')
                    ->modalWidth(Width::Large)
                    ->action(function (CaseModel $record, array $data): void {
                        $this->applyAdminChange(
                            $record,
                            ['status' => (string) $data['status']],
                            (string) $data['reason'],
                            'Status updated',
                        );
                    }),
                Action::make('remove_media')
                    ->label('Remove media')
                    ->icon('heroicon-o-eye-slash')
                    ->color('danger')
                    ->visible(fn (CaseModel $record): bool => ($this->authenticatedUser()?->isAdmin() ?? false)
                        && $record->media()->whereNull('removed_at')->get()->contains(
                            fn (Media $media): bool => $media->hasActiveFiles(),
                        ))
                    ->modalHeading('Remove media from case')
                    ->modalDescription('Select one file to remove from the active case media. The file is retained for the audit trail.')
                    ->modalWidth(Width::FourExtraLarge)
                    ->modalSubmitActionLabel('Confirm removal')
                    ->requiresConfirmation()
                    ->form([
                        Forms\Components\Radio::make('media_file')
                            ->label('Select a file')
                            ->options(fn (CaseModel $record): array => $this->getMediaRemovalOptions($record))
                            ->columns(2)
                            ->extraAttributes([
                                'class' => implode(' ', [
                                    '[&_.fi-fo-radio-label]:flex',
                                    '[&_.fi-fo-radio-label]:items-stretch',
                                    '[&_.fi-fo-radio-label]:gap-3',
                                    '[&_.fi-fo-radio-label]:rounded-xl',
                                    '[&_.fi-fo-radio-label]:border',
                                    '[&_.fi-fo-radio-label]:border-slate-200',
                                    '[&_.fi-fo-radio-label]:p-3',
                                    '[&_.fi-fo-radio-label]:transition-colors',
                                    '[&_.fi-fo-radio-label:hover]:border-slate-300',
                                    '[&_.fi-fo-radio-label:has(.fi-radio-input:checked)]:border-[#00205b]',
                                    '[&_.fi-fo-radio-label:has(.fi-radio-input:checked)]:bg-blue-50',
                                    '[&_.fi-fo-radio-label:has(.fi-radio-input:checked)]:ring-2',
                                    '[&_.fi-fo-radio-label:has(.fi-radio-input:checked)]:ring-blue-100',
                                    '[&_.fi-fo-radio-label-text]:min-w-0',
                                    '[&_.fi-fo-radio-label-text]:flex-1',
                                    '[&_.fi-fo-radio-label-text>p]:m-0',
                                ]),
                            ])
                            ->columnSpanFull()
                            ->required(),
                        Forms\Components\Textarea::make('reason')
                            ->label('Reason for removal')
                            ->required()
                            ->maxLength(1000),
                    ])
                    ->action(function (CaseModel $record, array $data): void {
                        $user = $this->authenticatedUser();
                        abort_unless($user?->isAdmin(), 403);

                        $selection = array_pad(explode(':', (string) ($data['media_file'] ?? ''), 2), 2, null);
                        abort_unless(
                            is_string($selection[0]) && ctype_digit($selection[0])
                            && is_string($selection[1]) && ctype_digit($selection[1]),
                            404,
                        );

                        $media = $record->media()->whereNull('removed_at')->findOrFail((int) $selection[0]);
                        $path = $media->getFilePaths()[(int) $selection[1]] ?? null;
                        abort_unless(is_string($path) && ! $media->isFileRemoved($path), 404);

                        DB::transaction(function () use ($record, $media, $data, $user, $path): void {
                            $media->markFileRemoved($path, (int) $user->id, (string) $data['reason']);

                            CaseLog::create([
                                'case_id' => $record->getKey(),
                                'user_id' => $user->id,
                                'action' => 'MEDIA_REMOVED',
                                'role' => $user->role,
                                'description' => "A file from media #{$media->getKey()} \"{$media->title}\" was removed from the active case media. The file is retained.",
                                'metadata' => [
                                    'media_id' => $media->getKey(),
                                    'reason' => (string) $data['reason'],
                                    'files' => [['path' => $path, 'sha256' => $media->hashFor($path)]],
                                ],
                                'ip_address' => request()->ip(),
                            ]);
                        });

                        $this->record->refresh();

                        Notification::make()->title('Media removed from the case')->success()->send();
                    }),
                Action::make('create_exhibit')
                    ->label('Create Exhibit')
                    ->icon('heroicon-o-building-library')
                    ->color('primary')
                    ->visible(fn (): bool => $this->authenticatedUser()?->isAdmin() ?? false)
                    ->form([
                        Forms\Components\CheckboxList::make('photos')
                            ->label('Select photographs for the exhibit')
                            ->options(fn (CaseModel $record): array => $this->getExhibitPhotoOptions($record))
                            ->allowHtml()
                            ->maxItems(self::MAX_EXHIBIT_PHOTOS)
                            ->extraAttributes([
                                'class' => implode(' ', [
                                    '[&_.fi-fo-checkbox-list-option]:flex',
                                    '[&_.fi-fo-checkbox-list-option]:items-center',
                                    '[&_.fi-fo-checkbox-list-option]:gap-3',
                                    '[&_.fi-fo-checkbox-list-option]:rounded-xl',
                                    '[&_.fi-fo-checkbox-list-option]:border',
                                    '[&_.fi-fo-checkbox-list-option]:border-slate-200',
                                    '[&_.fi-fo-checkbox-list-option]:p-3',
                                    '[&_.fi-fo-checkbox-list-option]:transition-colors',
                                    '[&_.fi-fo-checkbox-list-option:hover]:border-slate-300',
                                    '[&_.fi-fo-checkbox-list-option:has(.fi-checkbox-input:checked)]:border-[#00205b]',
                                    '[&_.fi-fo-checkbox-list-option:has(.fi-checkbox-input:checked)]:bg-blue-50',
                                    '[&_.fi-fo-checkbox-list-option:has(.fi-checkbox-input:checked)]:ring-2',
                                    '[&_.fi-fo-checkbox-list-option:has(.fi-checkbox-input:checked)]:ring-blue-100',
                                    '[&_.fi-checkbox-input]:h-5',
                                    '[&_.fi-checkbox-input]:w-5',
                                    '[&_.fi-checkbox-input]:cursor-pointer',
                                    '[&_.fi-checkbox-input]:accent-[#00205b]',
                                    '[&_.fi-fo-checkbox-list-option-text]:min-w-0',
                                    '[&_.fi-fo-checkbox-list-option-text]:flex-1',
                                ]),
                            ])
                            ->required()
                            ->columns(2),
                    ])
                    ->modalHeading('Create exhibit')
                    ->modalWidth(Width::ExtraLarge)
                    ->action(function (CaseModel $record, array $data) {
                        return redirect()->route('cases.exhibit.preview', [
                            'case' => $record->getKey(),
                            'photos' => implode(',', array_map('strval', $data['photos'] ?? [])),
                        ]);
                    }),
            ])
                ->label('Manage case')
                ->icon('heroicon-o-ellipsis-horizontal')
                ->color('gray')
                ->button()
                ->visible(fn (): bool => $this->authenticatedUser()?->isAdmin() ?? false),

            Action::make('view_logs')
                ->label('Logs')
                ->icon('heroicon-o-clipboard-document-list')
                ->color('gray')
                ->modalHeading(fn (CaseModel $record) => "Case Audit Trail - {$record->scene_reference_number}")
                ->modalWidth(Width::ExtraLarge)
                ->modalContent(fn (CaseModel $record) => view('filament.pages.case-logs-modal', ['logs' => $record->logs()->with('user')->get()])),
        ];
    }

    /** Reassign / status change: admin only, reason mandatory, written to the audit log by CaseObserver. */
    protected function applyAdminChange(CaseModel $record, array $attributes, string $reason, string $successTitle): void
    {
        abort_unless($this->authenticatedUser()?->isAdmin(), 403);

        try {
            $record->auditReason = $reason;
            $record->update($attributes);
        } catch (EvidenceProtectionException $e) {
            Notification::make()->title('Not changed')->body($e->getMessage())->danger()->send();

            return;
        }

        $this->record->refresh();

        Notification::make()->title($successTitle)->success()->send();
    }

    /**
     * @return array<string, HtmlString>
     */
    protected function getMediaRemovalOptions(CaseModel $record): array
    {
        $options = [];
        $disk = EvidenceStorage::disk();

        foreach ($record->media()->whereNull('removed_at')->orderBy('id')->get() as $media) {
            foreach ($media->getFilePaths() as $index => $path) {
                if ($media->isFileRemoved($path)) {
                    continue;
                }

                $isAvailable = EvidenceStorage::isAcceptablePath($path) && $disk->exists($path);
                $mime = $isAvailable ? ($disk->mimeType($path) ?: '') : '';
                $url = $isAvailable ? e(EvidenceStorage::urlFor($media, $index)) : '';

                if ($url !== '' && str_starts_with($mime, 'image/')) {
                    $preview = '<img class="block h-28 w-full object-cover" src="'.$url.'" alt="Media preview" loading="lazy">';
                } elseif ($url !== '' && str_starts_with($mime, 'video/')) {
                    $preview = '<video class="block h-28 w-full object-cover" muted playsinline preload="metadata" src="'.$url.'"></video>';
                } else {
                    $preview = '<span class="grid h-28 w-full place-items-center bg-slate-100 text-xs text-slate-600">Preview unavailable</span>';
                }

                $option = '<span class="grid w-full gap-2">'
                    .'<span class="text-sm font-bold text-[#00205b]">'.e($media->title ?: 'Untitled media').'</span>'
                    .'<span class="group relative block overflow-hidden rounded-lg border border-slate-200 bg-slate-950">'
                    .$preview
                    .'<span class="pointer-events-none absolute inset-0 grid place-items-center bg-red-800/85 text-sm font-semibold text-white opacity-0 transition group-hover:opacity-100" aria-hidden="true">Remove</span>'
                    .'</span></span>';

                $options[$media->getKey().':'.$index] = new HtmlString($option);
            }
        }

        return $options;
    }

    protected function authenticatedUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    public static function generateExhibitPdf(CaseModel $record, array $selectedPhotos)
    {
        $exhibits = self::getExhibitData($record, $selectedPhotos);
        self::logExhibit($record, $exhibits, 'EXHIBIT_GENERATED');

        return Pdf::loadView('filament.pages.case-exhibit-report', [
            'case' => $record,
            'exhibits' => $exhibits,
        ])->setPaper('a4', 'portrait')->stream('Exhibit_'.Str::slug($record->scene_reference_number).'.pdf');
    }

    public static function getExhibitData(CaseModel $record, array $selectedPhotos): array
    {
        if (count($selectedPhotos) > self::MAX_EXHIBIT_PHOTOS || collect($selectedPhotos)->contains(
            fn (mixed $photo): bool => ! is_string($photo) || ! preg_match('/^\d+:\d+$/D', $photo),
        )) {
            throw ValidationException::withMessages([
                'photos' => 'Select no more than 20 valid photographs per exhibit.',
            ]);
        }

        $record->load(['media.uploader', 'station', 'photographer']);

        return self::buildExhibits($record, $selectedPhotos);
    }

    /** Every time evidence is put into an exhibit, record which files and whether their hashes still match. */
    public static function logExhibit(CaseModel $record, array $exhibits, string $action): void
    {
        CaseLog::create([
            'case_id' => $record->getKey(),
            'user_id' => Auth::id(),
            'action' => $action,
            'role' => Auth::user()?->role ?? 'SYSTEM',
            'description' => count($exhibits).' photograph(s) included in exhibit.',
            'metadata' => [
                'files' => array_map(fn (array $exhibit) => [
                    'media_id' => $exhibit['media']->getKey(),
                    'path' => $exhibit['path'],
                    'sha256' => $exhibit['hash'],
                    'matches_upload_hash' => $exhibit['verified'],
                ], $exhibits),
            ],
            'ip_address' => request()->ip(),
        ]);
    }

    protected function getExhibitPhotoOptions(CaseModel $record): array
    {
        $options = [];
        $disk = EvidenceStorage::disk();

        foreach ($record->media()->whereNull('removed_at')->orderBy('id')->get() as $media) {
            foreach ($media->getFilePaths() as $index => $path) {
                if ($media->isFileRemoved($path) || ! EvidenceStorage::isAcceptablePath($path) || ! $disk->exists($path)) {
                    continue;
                }

                if (! str_starts_with((string) ($disk->mimeType($path) ?: ''), 'image/')) {
                    continue;
                }

                $imageUrl = e(EvidenceStorage::urlFor($media, $index));

                $options[$media->getKey().':'.$index] = '<img class="block h-32 w-full cursor-pointer rounded-lg bg-slate-100 object-contain" src="'.$imageUrl.'" alt="Photograph '.($index + 1).'">';
            }
        }

        return $options;
    }

    protected static function buildExhibits(CaseModel $record, array $selectedPhotos): array
    {
        $selectedPhotos = array_fill_keys(array_map('strval', $selectedPhotos), true);
        $qrData = implode("\n", [
            $record->scene_reference_number,
            $record->photographer?->name ?? 'Not recorded',
            $record->photographer?->phone_number ?? 'Not recorded',
        ]);
        $qrCode = (new QRCode(new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => true,
            'quietzoneSize' => 2,
        ])))->render($qrData);
        $exhibits = [];
        $disk = EvidenceStorage::disk();
        $totalSize = 0;

        foreach ($record->media as $media) {
            if ($media->isRemoved()) {
                continue;
            }

            foreach ($media->getFilePaths() as $index => $path) {
                if (! isset($selectedPhotos[$media->getKey().':'.$index]) || $media->isFileRemoved($path)) {
                    continue;
                }

                if (! EvidenceStorage::isAcceptablePath($path) || ! $disk->exists($path)) {
                    continue;
                }

                $mime = $disk->mimeType($path) ?: 'application/octet-stream';
                if (! str_starts_with($mime, 'image/')) {
                    continue;
                }

                $absolutePath = $disk->path($path);
                $fileSize = (int) $disk->size($path);
                if ($totalSize + $fileSize > self::MAX_EXHIBIT_SIZE_BYTES) {
                    throw ValidationException::withMessages([
                        'photos' => 'The selected photographs exceed the 50 MB exhibit limit.',
                    ]);
                }

                $totalSize += $fileSize;
                $hash = hash_file('sha256', $absolutePath);
                $recorded = $media->hashFor($path);

                $exhibits[] = [
                    'media' => $media,
                    'path' => $path,
                    'image' => 'data:'.$mime.';base64,'.base64_encode(file_get_contents($absolutePath)),
                    'hash' => $hash,
                    'recorded_hash' => $recorded,
                    // true = matches the hash recorded at upload, false = file has changed, null = no hash on record
                    'verified' => $recorded === null ? null : hash_equals($recorded, $hash),
                    'qr_code' => $qrCode,
                ];
            }
        }

        return $exhibits;
    }
}
