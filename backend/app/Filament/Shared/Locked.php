<?php

namespace App\Filament\Shared;

use App\Enums\Feature;
use App\Filament\App\Pages\YourPlan;
use App\Support\FeatureGate;
use App\Support\Tenant;
use Filament\Actions\Action;
use Filament\Schemas\Components\Callout;
use Filament\Support\Icons\Heroicon;

/**
 * A clear "Locked" box at the top of a form part whose plan feature the restaurant does not have:
 * lock icon, which plan has it, and (for the owner) a button to the "Your plan" page.
 * Shows nothing when the feature is in the plan. Pair it with ->disabled(fn () => ! FeatureGate::allows(...)).
 */
final class Locked
{
    public static function callout(Feature $feature): Callout
    {
        return Callout::make('Locked: not in your plan')
            ->description(fn () => FeatureGate::hint($feature))
            ->icon(Heroicon::OutlinedLockClosed)
            ->warning()
            ->visible(fn () => Tenant::current() !== null && ! FeatureGate::allows($feature))
            ->footer([
                Action::make('seePlans')
                    ->label('See plans')
                    ->link()
                    ->url(fn () => YourPlan::getUrl())
                    ->visible(fn () => YourPlan::canAccess()),
            ])
            ->columnSpanFull();
    }
}
