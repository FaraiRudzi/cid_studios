<?php

namespace App\Filament\Widgets;

use App\Models\CaseModel;
use App\Models\User;
use Carbon\Carbon;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Auth;

class CaseCreationTrendChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected ?string $heading = 'Cases Created';

    protected ?string $description = 'New cases recorded over the last six months.';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isAdmin();
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $firstMonth = now()->startOfMonth()->subMonths(5);
        $lastMonth = now()->endOfMonth();
        $query = CaseModel::query()
            ->whereBetween('created_at', [$firstMonth, $lastMonth]);
        $user = Auth::user();

        if (! ($user instanceof User && $user->isAdmin())) {
            $query->where('photographer_id', $user instanceof User ? $user->id : 0);
        }

        $counts = $query->get(['created_at'])
            ->groupBy(fn (CaseModel $case): string => $case->created_at->format('Y-m'))
            ->map(fn ($cases): int => $cases->count());

        $months = collect(range(0, 5))
            ->map(fn (int $offset): Carbon => $firstMonth->copy()->addMonths($offset));

        return [
            'datasets' => [[
                'label' => 'Cases',
                'data' => $months->map(fn (Carbon $month): int => $counts->get($month->format('Y-m'), 0))->all(),
                'borderColor' => '#1d4e89',
                'backgroundColor' => 'rgba(29, 78, 137, 0.15)',
                'fill' => true,
                'tension' => 0.35,
            ]],
            'labels' => $months->map(fn (Carbon $month): string => $month->format('M Y'))->all(),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                ],
            ],
        ];
    }
}
