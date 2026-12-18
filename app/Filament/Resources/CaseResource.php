<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CaseResource\Pages;
use App\Models\CaseLog;
use App\Models\CaseModel;
use App\Models\Media;
use App\Models\Person;
use App\Models\User;
use App\Services\EvidenceStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

class CaseResource extends Resource
{
    protected static ?string $model = CaseModel::class;

    protected static ?string $navigationLabel = 'Cases';

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-folder-open';

    public static function getModelLabel(): string
    {
        return 'Case';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Cases';
    }

    public static function canViewAny(): bool
    {
        $user = static::authenticatedUser();

        return $user !== null && in_array($user->role, ['ADMIN', 'PHOTOGRAPHER'], true);
    }

    public static function canCreate(): bool
    {
        return static::authenticatedUser()?->role === 'ADMIN';
    }

    public static function canView(Model $record): bool
    {
        return static::authenticatedUser()?->canAccessCase($record) ?? false;
    }

    /** Only the assigned photographer, and only while the case is not closed or archived. */
    public static function canEdit(Model $record): bool
    {
        $user = static::authenticatedUser();

        return $user !== null
            && $user->isPhotographer()
            && $user->canAccessCase($record)
            && ! $record->isLocked();
    }

    /** Cases are never deleted; they are closed or archived. */
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['people', 'media', 'station', 'photographer']);

        $user = static::authenticatedUser();

        if ($user?->isPhotographer()) {
            $query->where('photographer_id', $user->id);
        }

        return $query;
    }

    /** Statuses available when creating a case; updates use the admin-only case action. */
    protected static function statusOptions(): array
    {
        return array_combine(CaseModel::PHOTOGRAPHER_STATUSES, CaseModel::PHOTOGRAPHER_STATUSES);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\TextInput::make('scene_reference_number')
                ->label('Scene Reference')
                ->placeholder('Auto-generated')
                ->disabled()
                ->dehydrated(false),

            Forms\Components\TextInput::make('reference_number')
                ->label('Station Reference (CR Number)')
                ->required(fn (string $context): bool => $context === 'create')
                ->maxLength(100),

            Forms\Components\Select::make('station_id')
                ->relationship('station', 'name')
                ->searchable()
                ->preload()
                ->required(fn (string $context): bool => $context === 'create'),

            Forms\Components\Select::make('case_type')
                ->options([
                    'Sudden Death' => 'Sudden Death',
                    'Murder' => 'Murder',
                    'ID Parade' => 'ID Parade',
                    'Indications' => 'Indications',
                    'Other' => 'Other',
                ])
                ->rule('in:Sudden Death,Murder,ID Parade,Indications,Other')
                ->required(fn (string $context): bool => $context === 'create'),

            Forms\Components\Select::make('photographer_id')
                ->label('Assigned Photographer')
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
                ->required()
                ->visible(fn () => Auth::user()?->role === 'ADMIN'),

            Forms\Components\Select::make('status')
                ->options(fn (): array => static::statusOptions())
                ->default('OPEN')
                ->rule('in:OPEN,PENDING_REVIEW')
                ->required(fn (string $context): bool => $context === 'create')
                ->visible(fn (): bool => static::authenticatedUser()?->isAdmin() ?? false),

            Forms\Components\Textarea::make('circumstances')
                ->rows(4)
                ->maxLength(10000),

            Forms\Components\TextInput::make('cause_of_death')
                ->maxLength(255),

            Forms\Components\Repeater::make('people')
                ->label('Case participants')
                ->addActionLabel('Add person')
                ->maxItems(50)
                ->itemLabel(fn (array $state): ?string => (
                    ($state['role'] ?? null)
                        ? ucfirst($state['role']).' • '.trim((($state['first_name'] ?? '').' '.($state['surname'] ?? '')))
                        : 'New person'
                ))
                ->collapsed()
                ->schema([
                    Forms\Components\Select::make('role')
                        ->options([
                            'informant' => 'Informant',
                            'deceased' => 'Deceased',
                            'accused' => 'Accused',
                            'complainant' => 'Complainant',
                            'witness' => 'Witness',
                            'other' => 'Other',
                        ])
                        ->rule('in:informant,deceased,accused,complainant,witness,other')
                        ->required()
                        ->placeholder('Select role'),

                    Forms\Components\TextInput::make('first_name')
                        ->required()
                        ->maxLength(100),

                    Forms\Components\TextInput::make('surname')
                        ->required()
                        ->maxLength(100),

                    Forms\Components\TextInput::make('id_number')
                        ->label('ID Number')
                        ->live()
                        ->inputMode('text')
                        ->rule('regex:/^\d{2}-\d{6,7}[A-Z]\d{2}$/i')
                        ->maxLength(20)
                        ->helperText('Format: 18-118656Q18'),

                    Forms\Components\Radio::make('gender')
                        ->options([
                            'MALE' => 'MALE',
                            'FEMALE' => 'FEMALE',
                            'UNKNOWN' => 'UNKNOWN',
                        ])
                        ->rule('in:MALE,FEMALE,UNKNOWN')
                        ->inline()
                        ->columnSpanFull(),

                    Forms\Components\TextInput::make('phone_number')
                        ->live()
                        ->tel()
                        ->inputMode('tel')
                        ->rule('regex:/^(?:\+263|00263|0)(?:7[1-8]|7[7-9])\d{7}$/')
                        ->maxLength(13),

                    Forms\Components\Textarea::make('address')
                        ->rows(2)
                        ->maxLength(2000),

                    Forms\Components\Textarea::make('notes')
                        ->maxLength(2000),
                ])->defaultItems(0),

        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Case Overview')
                    ->schema([
                        TextEntry::make('scene_reference_number')->label('Scene Reference'),
                        TextEntry::make('reference_number')->label('CR Number'),
                        TextEntry::make('station.name')->label('Station'),
                        TextEntry::make('case_type'),
                        TextEntry::make('photographer.name')->label('Photographer'),
                        TextEntry::make('status')->badge(),
                    ])
                    ->columns(3)
                    ->columnSpanFull(),

                Grid::make(['default' => 1, 'lg' => 2])
                    ->schema([
                        Grid::make(1)
                            ->schema([
                                Section::make('Circumstances')
                                    ->schema([
                                        TextEntry::make('circumstances')->columnSpanFull()->placeholder('No circumstances recorded.'),
                                        TextEntry::make('cause_of_death')->label('Cause of death'),
                                    ])
                                    ->columns(2),

                                Section::make('Persons Involved')
                                    ->schema([
                                        ViewEntry::make('people')
                                            ->label('')
                                            ->state(fn (CaseModel $record) => $record->people()->get())
                                            ->view('filament.case-people-grid')
                                            ->columnSpanFull(),
                                    ]),
                            ])
                            ->columnSpan(1),

                        Section::make('Case Media')
                            ->description(fn (): ?string => static::authenticatedUser()?->isPhotographer()
                                ? 'Review uploaded photos and videos. Select a file to open it.'
                                : null)
                            ->schema([
                                ViewEntry::make('media')
                                    ->hiddenLabel()
                                    ->state(fn (CaseModel $record) => $record->media()->orderBy('id')->get())
                                    ->view('filament.case-media-grid')
                                    ->columnSpanFull(),
                            ])
                            ->columnSpan(1),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('scene_reference_number')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('reference_number')->label('CR Number')->searchable(),
                Tables\Columns\TextColumn::make('case_type')->badge()->searchable()->sortable(),
                Tables\Columns\TextColumn::make('station.name')->label('Station')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('photographer.first_name')
                    ->label('Photographer')
                    ->state(fn (CaseModel $record): string => $record->photographer?->getFilamentName() ?? 'Not assigned')
                    ->searchable(
                        query: fn (Builder $query, string $search): Builder => $query->whereHas(
                            'photographer',
                            fn (Builder $query): Builder => $query
                                ->where('first_name', 'like', "%{$search}%")
                                ->orWhere('surname', 'like', "%{$search}%"),
                        ),
                    )
                    ->sortable(),
                Tables\Columns\TextColumn::make('status')->badge()->searchable()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('case_type')
                    ->options([
                        'Sudden Death' => 'Sudden Death',
                        'Murder' => 'Murder',
                        'ID Parade' => 'ID Parade',
                        'Indications' => 'Indications',
                        'Other' => 'Other',
                    ]),
                Tables\Filters\SelectFilter::make('station_id')
                    ->label('Station')
                    ->relationship('station', 'name')
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('photographer_id')
                    ->label('Photographer')
                    ->options(fn (): array => User::query()
                        ->where('role', 'PHOTOGRAPHER')
                        ->orderBy('first_name')
                        ->get()
                        ->mapWithKeys(fn (User $user): array => [$user->getKey() => $user->getFilamentName()])
                        ->all())
                    ->searchable(),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'OPEN' => 'OPEN',
                        'PENDING_REVIEW' => 'PENDING_REVIEW',
                        'CLOSED' => 'CLOSED',
                        'ARCHIVED' => 'ARCHIVED',
                    ]),
            ])
            ->actions([
                ViewAction::make()->visible(fn (CaseModel $record) => static::canView($record)),
                EditAction::make()->visible(fn (CaseModel $record) => static::canEdit($record)),
            ])
            ->recordActionsColumnLabel('Actions')
            ->toolbarActions([
                Action::make('newCase')
                    ->label('New Case')
                    ->icon('heroicon-o-plus')
                    ->url(Pages\CreateCase::getUrl())
                    ->visible(fn (): bool => static::authenticatedUser()?->isAdmin() ?? false),
            ]);
    }

    protected static function authenticatedUser(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    /**
     * Links people to a case. Person rows are shared between cases, so a Person row is
     * never modified from here: identical details reuse the row, any difference creates
     * a new one. Adding, removing and changing participants is written to the audit log.
     */
    public static function syncCasePeople(CaseModel $case, array $people): void
    {
        $before = $case->people()->get()
            ->mapWithKeys(fn (Person $person) => [$person->getKey() => [
                'role' => (string) $person->pivot->role,
                'notes' => $person->pivot->notes,
            ]])
            ->all();

        $validRoles = ['informant', 'deceased', 'accused', 'complainant', 'witness', 'other'];
        $payload = [];

        foreach ($people as $personData) {
            if (! is_array($personData)) {
                continue;
            }

            $firstName = trim((string) ($personData['first_name'] ?? ''));
            $surname = trim((string) ($personData['surname'] ?? ''));

            if ($firstName === '' && $surname === '') {
                continue;
            }

            $person = Person::query()->firstOrCreate([
                'first_name' => $firstName,
                'surname' => $surname,
                'id_number' => static::blankToNull($personData['id_number'] ?? null),
                'gender' => static::blankToNull($personData['gender'] ?? null) ?? 'UNKNOWN',
                'email' => static::blankToNull($personData['email'] ?? null),
                'phone_number' => static::blankToNull($personData['phone_number'] ?? null),
                'address' => static::blankToNull($personData['address'] ?? null),
            ]);

            $role = strtolower((string) ($personData['role'] ?? 'other'));

            $payload[$person->getKey()] = [
                'role' => in_array($role, $validRoles, true) ? $role : 'other',
                'notes' => static::blankToNull($personData['notes'] ?? null),
            ];
        }

        $case->people()->sync($payload);

        $after = $payload;
        $added = array_diff_key($after, $before);
        $removed = array_diff_key($before, $after);
        $changed = array_filter(
            array_intersect_key($after, $before),
            fn (array $row, int|string $id) => $row !== $before[$id],
            ARRAY_FILTER_USE_BOTH,
        );

        if ($added === [] && $removed === [] && $changed === []) {
            return;
        }

        // Person IDs and roles only: identities stay in the people table, not in the immutable log.
        CaseLog::create([
            'case_id' => $case->getKey(),
            'user_id' => Auth::id(),
            'action' => 'PEOPLE_UPDATED',
            'role' => Auth::user()?->role ?? 'SYSTEM',
            'description' => sprintf(
                'Case participants updated: %d added, %d removed, %d changed.',
                count($added), count($removed), count($changed),
            ),
            'metadata' => [
                'added' => array_map(fn (array $row) => ['role' => $row['role']], $added),
                'removed' => array_map(fn (array $row) => ['role' => $row['role']], $removed),
                'changed' => array_map(fn (array $row, $id) => [
                    'from_role' => $before[$id]['role'],
                    'to_role' => $row['role'],
                    'notes_changed' => $row['notes'] !== $before[$id]['notes'],
                ], $changed, array_keys($changed)),
            ],
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * Append-only. Adds NEW files to the case, hashes them, and logs each upload.
     * It never deletes or rewrites existing media, and it ignores anything that is not
     * an existing file inside the evidence store that no case has already claimed.
     */
    public static function syncCaseMedia(CaseModel $case, array $media): void
    {
        if ($media === []) {
            return;
        }

        $user = static::authenticatedUser();

        if ($user === null || ! static::canEdit($case)) {
            throw new AuthorizationException('You cannot add media to this case.');
        }

        $disk = EvidenceStorage::disk();
        $known = $case->media()->get()->flatMap(fn (Media $existing) => $existing->getFilePaths())->all();
        $totalUploadSize = 0;
        $totalUploadFiles = 0;

        foreach ($media as $item) {
            if (! is_array($item)) {
                continue;
            }

            $paths = collect(Arr::flatten(Arr::wrap($item['file_path'] ?? [])))
                ->map(fn ($path) => is_string($path) ? trim($path) : null)
                ->filter(fn ($path) => EvidenceStorage::isAcceptablePath($path))
                ->unique()
                ->reject(fn (string $path) => in_array($path, $known, true)
                    || ! $disk->exists($path)
                    || static::isClaimedByAnyCase($path))
                ->values();

            if ($paths->isEmpty()) {
                continue;
            }

            $totalUploadFiles += $paths->count();
            if ($totalUploadFiles > EvidenceStorage::MAX_FILES_PER_UPLOAD) {
                throw ValidationException::withMessages([
                    'file_path' => 'You can upload no more than 5 files at once.',
                ]);
            }

            $hashes = [];
            $size = 0;
            $mimes = [];

            foreach ($paths as $path) {
                $fileSize = (int) $disk->size($path);
                if ($fileSize > EvidenceStorage::MAX_FILE_SIZE_KB * 1024) {
                    throw ValidationException::withMessages([
                        'file_path' => 'Each evidence file must be 100 MB or smaller.',
                    ]);
                }

                $totalUploadSize += $fileSize;
                if ($totalUploadSize > EvidenceStorage::MAX_UPLOAD_SIZE_BYTES) {
                    throw ValidationException::withMessages([
                        'file_path' => 'The combined upload size must be 500 MB or smaller.',
                    ]);
                }

                $mime = $disk->mimeType($path) ?: 'application/octet-stream';
                if (! in_array($mime, EvidenceStorage::ACCEPTED_TYPES, true)) {
                    throw ValidationException::withMessages([
                        'file_path' => 'The uploaded file type is not supported.',
                    ]);
                }

                $hashes[$path] = EvidenceStorage::sha256($path);
                $size += $fileSize;
                $mimes[] = $mime;
            }

            $mimes = array_values(array_unique($mimes));
            $title = mb_substr(static::blankToNull($item['title'] ?? null) ?? 'Untitled media', 0, 255);

            $record = $case->media()->create([
                'uploaded_by' => $user->id, // always the authenticated user, never a form value
                'title' => $title,
                'category' => 'General Scene',
                'file_path' => $paths->all(),
                'file_hashes' => $hashes,
                'file_type' => count($mimes) === 1 ? $mimes[0] : 'mixed',
                'file_size' => $size,
            ]);

            $known = array_merge($known, $paths->all());

            CaseLog::create([
                'case_id' => $case->getKey(),
                'user_id' => $user->id,
                'action' => 'MEDIA_UPLOADED',
                'role' => $user->role,
                'description' => sprintf(
                    'Media uploaded by %s: %s (%d file%s).',
                    $user->name, $record->title, $paths->count(), $paths->count() === 1 ? '' : 's',
                ),
                'metadata' => [
                    'media_id' => $record->getKey(),
                    'title' => $record->title,
                    'files' => collect($hashes)
                        ->map(fn ($hash, $path) => ['path' => $path, 'sha256' => $hash])
                        ->values()
                        ->all(),
                ],
                'ip_address' => request()->ip(),
            ]);
        }
    }

    protected static function isClaimedByAnyCase(string $path): bool
    {
        // LIKE narrows the candidates; the exact comparison is done in PHP.
        return Media::query()
            ->where('file_path', 'like', '%'.basename($path).'%')
            ->get(['id', 'file_path'])
            ->contains(fn (Media $candidate) => in_array($path, $candidate->getFilePaths(), true));
    }

    protected static function blankToNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCases::route('/'),
            'create' => Pages\CreateCase::route('/create'),
            'view' => Pages\ViewCase::route('/{record}'),
            'edit' => Pages\EditCase::route('/{record}/edit'),
        ];
    }
}
