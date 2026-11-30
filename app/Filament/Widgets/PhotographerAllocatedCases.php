<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\CaseResource;
use App\Models\CaseModel;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;

class PhotographerAllocatedCases extends TableWidget
{
    protected static bool $isLazy = false;

    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'My Allocated Cases';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isPhotographer();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(CaseModel::query()
                ->with('station')
                ->where('photographer_id', Auth::id()))
            ->columns([
                TextColumn::make('scene_reference_number')
                    ->label('Scene Reference')
                    ->url(fn (CaseModel $record): string => CaseResource::getUrl('view', ['record' => $record]))
                    ->tooltip('Open case details and review uploaded media')
                    ->color('primary')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('reference_number')
                    ->label('CR Number')
                    ->searchable(),
                TextColumn::make('case_type')
                    ->badge(),
                TextColumn::make('station.name')
                    ->label('Station'),
                TextColumn::make('status')
                    ->badge(),
                TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime('d M Y')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No cases allocated yet');
    }
}
