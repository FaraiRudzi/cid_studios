<?php

namespace App\Filament\Resources\StationResource\Pages;

use App\Filament\Resources\StationResource;
use App\Models\Station;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewStation extends ViewRecord
{
    protected static string $resource = StationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToStations')
                ->label('Back to Stations')
                ->icon('heroicon-o-arrow-left')
                ->url(StationResource::getUrl('index'))
                ->color('gray')
                ->outlined(),
            EditAction::make()
                ->outlined()
                ->visible(fn (Station $record): bool => StationResource::canEdit($record)),
            DeleteAction::make()
                ->outlined()
                ->visible(fn (Station $record): bool => StationResource::canDelete($record)),
        ];
    }
}
