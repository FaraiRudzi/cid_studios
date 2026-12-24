<?php

namespace App\Filament\Resources\StationResource\Pages;

use App\Filament\Resources\StationResource;
use App\Models\Station;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditStation extends EditRecord
{
    protected static string $resource = StationResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $station = $this->getRecord();

        if ($station instanceof Station) {
            $data['province_id'] = $station->district?->province_id;
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->outlined()
                ->visible(fn (Station $record): bool => StationResource::canDelete($record)),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()->label('Save Changes'),
            Action::make('cancel')
                ->label('Cancel')
                ->icon('heroicon-o-arrow-left')
                ->url(StationResource::getUrl('index'))
                ->color('gray')
                ->outlined(),
        ];
    }
}
