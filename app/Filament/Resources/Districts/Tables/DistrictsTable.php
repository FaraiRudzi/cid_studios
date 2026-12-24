<?php

namespace App\Filament\Resources\Districts\Tables;

use App\Filament\Resources\Districts\DistrictResource;
use App\Filament\Resources\Districts\Pages\CreateDistrict;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DistrictsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('province.name')
                    ->label('Province')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('stations_count')
                    ->label('Stations')
                    ->counts('stations')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('province_id')
                    ->relationship('province', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (): bool => DistrictResource::canViewAny()),
            ])
            ->toolbarActions([
                Action::make('newDistrict')
                    ->label('New District')
                    ->icon('heroicon-o-plus')
                    ->url(CreateDistrict::getUrl())
                    ->visible(fn (): bool => DistrictResource::canViewAny()),
            ]);
    }
}
