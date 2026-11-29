<?php

namespace App\Filament\App\Pages;

use App\Enums\Feature;
use App\Filament\Shared\Locked;
use App\Models\Branch;
use App\Services\Reports\BranchComparison;
use App\Support\BranchScope;
use App\Support\FeatureGate;
use App\Support\Money;
use App\Support\Tenant;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Every branch side by side: sales, bills, average bill, cancellations, best sellers and busy hours,
 * against the same length of time before. Chain plan (Feature::MultiBranchReports).
 * Shown to anyone who sees two or more branches (owners; managers of several branches).
 */
class CompareBranches extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static ?string $navigationLabel = 'Compare branches';

    protected static ?string $title = 'Compare branches';

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 5;

    /** Key of BranchComparison::PERIODS. */
    public string $period = '7';

    public static function canAccess(): bool
    {
        $company = Tenant::current();
        if (! $company) {
            return false;
        }

        $ids = BranchScope::ids();

        return $ids === null ? $company->branches()->count() > 1 : count($ids) > 1;
    }

    public function setPeriod(string $period): void
    {
        $this->period = array_key_exists($period, BranchComparison::PERIODS) ? $period : '7';
    }

    public function content(Schema $schema): Schema
    {
        if (! FeatureGate::allows(Feature::MultiBranchReports)) {
            return $schema->components([Locked::callout(Feature::MultiBranchReports)]);
        }

        return $schema->components([
            View::make('filament.app.pages.compare-branches')
                ->viewData(fn () => self::data(BranchComparison::PERIODS[$this->period] ?? BranchComparison::PERIODS['7'], $this->period))
                ->columnSpanFull(),
        ]);
    }

    /**
     * Everything the page shows, already formatted.
     *
     * @param  array{0: string, 1: int}  $period
     * @return array<string, mixed>
     */
    public static function data(array $period, string $key): array
    {
        $company = Tenant::current();
        $report = new BranchComparison($company, BranchScope::ids());
        [$label, $days] = $period;
        $range = $report->range($days);

        $branches = $report->branches();
        $now = $report->totals($range['from'], $range['to']);
        $before = $report->totals($range['before_from'], $range['before_to']);
        $best = $report->bestSellers($range['from'], $range['to']);
        $hours = $report->busyHours($range['from'], $range['to']);

        $money = fn (int $minor) => Money::format($minor, $company->currency);
        $empty = ['net' => 0, 'bills' => 0, 'orders' => 0, 'cancelled' => 0, 'discounts' => 0, 'items' => 0, 'average' => 0];
        $changeCell = function (?int $change): array {
            return match (true) {
                $change === null => ['text' => '—', 'tone' => 'muted'],
                $change > 0 => ['text' => "▲ {$change}%", 'tone' => 'success'],
                $change < 0 => ['text' => '▼ '.abs($change).'%', 'tone' => 'danger'],
                default => ['text' => '0%', 'tone' => 'muted'],
            };
        };

        $rows = [];
        foreach ($branches as $branch) {
            $n = $now->get($branch->id, $empty);
            $b = $before->get($branch->id, $empty);
            $cancelRate = ($n['orders'] + $n['cancelled']) > 0 ? (int) round($n['cancelled'] * 100 / ($n['orders'] + $n['cancelled'])) : 0;

            $rows[] = [
                ['text' => $branch->name, 'strong' => true, 'sub' => $branch->is_active ? null : 'Switched off'],
                ['text' => $money($n['net']), 'strong' => true],
                $changeCell(BranchComparison::change($n['net'], $b['net'])),
                (string) $n['bills'],
                ['text' => $money($n['average']), 'sub' => $b['average'] ? 'was '.$money($b['average']) : null],
                ['text' => (string) $n['cancelled'], 'sub' => $n['cancelled'] ? $cancelRate.'% of orders' : null, 'tone' => $cancelRate >= 10 ? 'danger' : null],
                $n['discounts'] ? $money($n['discounts']) : ['text' => '—', 'tone' => 'muted'],
                $best->get($branch->id)?->first()['name'] ?? ['text' => '—', 'tone' => 'muted'],
            ];
        }

        $sum = fn ($set, string $f) => (int) $set->sum($f);
        $totalNet = $sum($now, 'net');
        $totalBills = $sum($now, 'bills');
        $leader = $branches->sortByDesc(fn (Branch $b) => $now->get($b->id, $empty)['net'])->first();
        $leaderNet = $leader ? $now->get($leader->id, $empty)['net'] : 0;
        $totalChange = BranchComparison::change($totalNet, $sum($before, 'net'));

        return [
            'period' => $key,
            'periods' => collect(BranchComparison::PERIODS)->map(fn ($p) => $p[0])->all(),
            'range' => Carbon::parse($range['from'])->format('j M').' – '.Carbon::parse($range['to'])->format('j M Y'),
            'compared' => 'Compared with '.Carbon::parse($range['before_from'])->format('j M').' – '.Carbon::parse($range['before_to'])->format('j M'),
            'stats' => [
                [
                    'label' => 'Sales, all branches',
                    'value' => $money($totalNet),
                    'sub' => match (true) {
                        $totalChange === null => 'Nothing to compare with',
                        $totalChange >= 0 => "Up {$totalChange}% on the {$days} days before",
                        default => 'Down '.abs($totalChange)."% on the {$days} days before",
                    },
                    'tone' => $totalChange === null ? null : ($totalChange >= 0 ? 'success' : 'danger'),
                ],
                ['label' => 'Paid bills', 'value' => (string) $totalBills],
                ['label' => 'Average bill', 'value' => $money($totalBills ? intdiv($totalNet, $totalBills) : 0)],
                [
                    'label' => 'Top branch',
                    'value' => $leaderNet > 0 ? $leader->name : '—',
                    'sub' => $leaderNet > 0 && $totalNet > 0 ? (int) round($leaderNet * 100 / $totalNet).'% of all sales' : null,
                ],
            ],
            'columns' => [
                ['label' => 'Branch'],
                ['label' => 'Sales', 'align' => 'end'],
                ['label' => 'vs before', 'align' => 'end'],
                ['label' => 'Bills', 'align' => 'end', 'from' => 'sm'],
                ['label' => 'Average bill', 'align' => 'end', 'from' => 'md'],
                ['label' => 'Cancelled', 'align' => 'end', 'from' => 'md'],
                ['label' => 'Discounts', 'align' => 'end', 'from' => 'lg'],
                ['label' => 'Best seller', 'from' => 'lg'],
            ],
            'rows' => $rows,
            'foot' => ['All branches', $money($totalNet), $changeCell($totalChange)['text'], (string) $totalBills, $money($totalBills ? intdiv($totalNet, $totalBills) : 0), (string) $sum($now, 'cancelled'), $money($sum($now, 'discounts')), ''],
            'best' => $branches->map(fn (Branch $branch) => [
                'branch' => $branch->name,
                'rows' => ($best->get($branch->id) ?? collect())->values()->map(fn (array $item, int $i) => [
                    (string) ($i + 1),
                    $item['name'],
                    (string) $item['quantity'],
                    $money($item['amount']),
                ])->all(),
            ])->values()->all(),
            'heat' => self::heat($branches, $hours),
        ];
    }

    /**
     * One grid per branch: weekdays × the hours anyone ordered in (at least 8:00–20:00), 0–4 shade levels.
     *
     * @return array<string, mixed>
     */
    private static function heat($branches, $hours): array
    {
        $used = collect($hours)->flatMap(fn (array $grid) => collect($grid)->flatMap(fn (array $byHour) => array_keys($byHour)));
        $first = min(8, (int) ($used->min() ?? 8));
        $last = max(20, (int) ($used->max() ?? 20));
        $range = range($first, $last);

        return [
            'hours' => $range,
            'days' => [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'],
            'branches' => $branches->map(function (Branch $branch) use ($hours, $range) {
                $grid = $hours->get($branch->id, []);
                $max = max(1, (int) collect($grid)->flatten()->max());
                $peak = null;
                $cells = [];
                foreach (range(1, 7) as $day) {
                    foreach ($range as $hour) {
                        $count = $grid[$day][$hour] ?? 0;
                        $cells[$day][$hour] = ['count' => $count, 'level' => $count === 0 ? 0 : (int) ceil($count * 4 / $max)];
                        if ($count > 0 && ($peak === null || $count > $peak['count'])) {
                            $peak = ['count' => $count, 'day' => $day, 'hour' => $hour];
                        }
                    }
                }

                return ['branch' => $branch->name, 'cells' => $cells, 'peak' => $peak];
            })->values()->all(),
        ];
    }
}
