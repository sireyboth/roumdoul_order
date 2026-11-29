<?php

namespace App\Filament\App\Resources\Feedback\Widgets;

use App\Models\Feedback;
use App\Support\BranchScope;
use App\Support\Tenant;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Average stars this week vs last week, and how many unhappy guests. Widgets are not tenant-scoped: filter here. */
class FeedbackOverview extends StatsOverviewWidget
{
    protected int|array|null $columns = ['default' => 2, '@xl' => 4, '!@lg' => 4];

    protected function getStats(): array
    {
        $company = Tenant::current();

        if (! $company) {
            return [];
        }

        $query = fn () => BranchScope::apply(Feedback::query()->where('company_id', $company->id));
        $week = $query()->where('created_at', '>=', now()->subDays(7));
        $lastWeek = $query()->whereBetween('created_at', [now()->subDays(14), now()->subDays(7)]);

        $average = $week->clone()->avg('rating');
        $before = $lastWeek->avg('rating');
        $count = $week->clone()->count();
        $low = $week->clone()->where('rating', '<=', Feedback::LOW)->count();
        $allTime = $query()->avg('rating');

        $change = $average !== null && $before !== null ? round((float) $average - (float) $before, 1) : null;

        return [
            Stat::make('Average, last 7 days', $average === null ? '—' : number_format((float) $average, 1).' ★')
                ->description(match (true) {
                    $change === null => 'No ratings the week before',
                    $change > 0 => "Up {$change} from the week before",
                    $change < 0 => 'Down '.abs($change).' from the week before',
                    default => 'Same as the week before',
                })
                ->color(match (true) {
                    $change === null || $change == 0.0 => 'gray',
                    $change > 0 => 'success',
                    default => 'danger',
                }),
            Stat::make('Ratings, last 7 days', (string) $count),
            Stat::make('Unhappy guests (1–3 ★)', (string) $low)
                ->description($low ? 'Read their comments below' : 'None this week')
                ->color($low ? 'danger' : 'success'),
            Stat::make('Average, all time', $allTime === null ? '—' : number_format((float) $allTime, 1).' ★'),
        ];
    }
}
