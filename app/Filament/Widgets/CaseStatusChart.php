<?php

namespace App\Filament\Widgets;

use App\Models\CaseModel;
use App\Models\User;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Auth;

class CaseStatusChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Cases by Status';

    protected ?string $description = 'Current case workload by status.';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isAdmin();
    }

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $query = CaseModel::query();
        $user = Auth::user();

        if (! ($user instanceof User && $user->isAdmin())) {
            $query->where('photographer_id', $user instanceof User ? $user->id : 0);
        }

        $counts = $query
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        if ($counts->isEmpty()) {
            return [];
        }

        $colors = [
            'OPEN' => '#1d4e89',
            'PENDING_REVIEW' => '#d4af37',
            'CLOSED' => '#16a34a',
            'ARCHIVED' => '#64748b',
        ];

        return [
            'datasets' => [[
                'data' => $counts->pluck('aggregate')->all(),
                'backgroundColor' => $counts->map(fn (CaseModel $case): string => $colors[$case->status] ?? '#94a3b8')->all(),
            ]],
            'labels' => $counts->pluck('status')->all(),
        ];
    }
}
