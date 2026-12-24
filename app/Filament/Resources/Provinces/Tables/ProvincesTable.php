<?php

namespace App\Filament\Resources\Provinces\Tables;

use App\Filament\Resources\Provinces\Pages\CreateProvince;
use App\Filament\Resources\Provinces\ProvinceResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProvincesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('districts_count')
                    ->label('Districts')
                    ->counts('districts')
                    ->sortable(),
            ])
            ->filters([])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (): bool => ProvinceResource::canViewAny()),
            ])
            ->toolbarActions([
                Action::make('newProvince')
                    ->label('New Province')
                    ->icon('heroicon-o-plus')
                    ->url(CreateProvince::getUrl())
                    ->visible(fn (): bool => ProvinceResource::canViewAny()),
            ]);
    }
}
