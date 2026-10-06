<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StationResource\Pages;
use App\Filament\Resources\StationResource\Pages\CreateStation;
use App\Filament\Resources\StationResource\Pages\EditStation;
use App\Filament\Resources\StationResource\Pages\ListStations;
use App\Models\Station;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class StationResource extends Resource
{
    protected static ?string $model = Station::class;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-map-pin';

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    public static function canViewAny(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isAdmin();
    }

    /** A station that has cases cannot be deleted (the foreign key would refuse it anyway). */
    public static function canDelete(Model $record): bool
    {
        return static::canViewAny() && ! $record->cases()->exists();
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Forms\Components\TextInput::make('name')
                ->required()
                ->maxLength(255),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Station Information')
                ->schema([
                    TextEntry::make('name')->label('Station Name'),
                    TextEntry::make('cases_count')
                        ->label('Assigned Cases')
                        ->state(fn (Station $record): int => $record->cases()->count())
                        ->badge(),
                ])
                ->columns(2),
            Section::make('Record Details')
                ->schema([
                    TextEntry::make('created_at')->label('Created')->dateTime('d M Y H:i'),
                    TextEntry::make('updated_at')->label('Last Updated')->dateTime('d M Y H:i'),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('cases_count')
                    ->label('Cases')
                    ->getStateUsing(fn (Station $record) => $record->cases()->count())
                    ->sortable(),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime('d M Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime('d M Y')
                    ->sortable(),
            ])
            ->filters([])
            ->actions([
                EditAction::make()->visible(fn (): bool => static::canViewAny()),
            ])
            ->recordActionsColumnLabel('Actions')
            ->bulkActions([
                DeleteBulkAction::make()->visible(fn (): bool => static::canViewAny()),
            ])
            ->toolbarActions([
                Action::make('newStation')
                    ->label('New Station')
                    ->icon('heroicon-o-plus')
                    ->url(CreateStation::getUrl())
                    ->visible(fn (): bool => static::canViewAny()),
            ])
            ->stackedOnMobile();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStations::route('/'),
            'create' => CreateStation::route('/create'),
            'view' => Pages\ViewStation::route('/{record}'),
            'edit' => EditStation::route('/{record}/edit'),
        ];
    }
}
