<?php

namespace App\Filament\App\Pages;

use App\Filament\App\Resources\DiningTables\DiningTableResource;
use App\Support\Tenant;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * First page after sign-in: a greeting, today's date, plan/trial status and the two things owners
 * do most from here (open the staff screens, print QR codes). Widgets below: setup checklist
 * (until done), sales numbers, charts, best sellers.
 */
class Dashboard extends BaseDashboard
{
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?string $navigationLabel = 'Today';

    public function getTitle(): string|Htmlable
    {
        $company = Tenant::current();
        $hour = (int) now($company?->timezone ?? config('app.timezone'))->format('G');
        $greeting = match (true) {
            $hour < 12 => 'Good morning',
            $hour < 18 => 'Good afternoon',
            default => 'Good evening',
        };
        $name = trim(strtok((string) auth()->user()?->name, ' ') ?: '');

        return $name !== '' ? "{$greeting}, {$name}" : $greeting;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $company = Tenant::current();

        if (! $company) {
            return null;
        }

        $parts = [$company->name, now($company->timezone)->format('l j F Y')];

        if ($company->status->value === 'trial' && $company->trial_ends_at) {
            $days = max(0, (int) now()->diffInDays($company->trial_ends_at, false));
            $parts[] = "Free trial: {$days} ".($days === 1 ? 'day' : 'days').' left';
        }

        return implode(' · ', $parts);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('staffScreens')
                ->label('Open staff screens')
                ->icon(Heroicon::OutlinedComputerDesktop)
                ->url(config('tok.frontend_url').'/staff', shouldOpenInNewTab: true),
            Action::make('qrCodes')
                ->label('Tables & QR codes')
                ->icon(Heroicon::OutlinedQrCode)
                ->color('gray')
                ->url(fn () => DiningTableResource::getUrl()),
        ];
    }
}
