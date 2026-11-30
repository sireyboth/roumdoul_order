<?php

namespace App\Filament\Admin\Resources\SecurityEvents;

use App\Filament\Admin\Resources\SecurityEvents\Pages\ListSecurityEvents;
use App\Models\SecurityEvent;
use App\Support\SecurityLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Refused or suspicious requests (wrong passwords and PINs, other restaurants' data,
 * rate limits, orders from outside the shop). Read only: where the team looks after
 * a Telegram attack alert. To stop a person, block them on Users.
 */
class SecurityEventResource extends Resource
{
    protected static ?string $model = SecurityEvent::class;

    protected static ?string $navigationLabel = 'Security events';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldExclamation;

    /** Plain words for each event, as the team reads them. */
    public static function labels(): array
    {
        return [
            SecurityLog::LOGIN_FAILED => 'Wrong password',
            SecurityLog::LOGIN_LOCKED => 'Sign-in locked',
            SecurityLog::PIN_FAILED => 'Wrong manager PIN',
            SecurityLog::ACCESS_DENIED => 'Access refused',
            SecurityLog::RATE_LIMITED => 'Too many requests',
            SecurityLog::LOCATION_REFUSED => 'Outside the shop',
            SecurityLog::ORDER_CAP => 'Too many open orders',
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('company:id,name'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->since()->dateTimeTooltip()->sortable(),
                TextColumn::make('event')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => static::labels()[$state] ?? $state)
                    ->color(fn (string $state) => in_array($state, [SecurityLog::ACCESS_DENIED, SecurityLog::PIN_FAILED, SecurityLog::LOGIN_LOCKED], true) ? 'danger' : 'warning'),
                TextColumn::make('email')->label('Account')->searchable()->placeholder('—'),
                TextColumn::make('ip')->label('Address')->searchable()->copyable(),
                TextColumn::make('subject')->label('Target')->searchable()->placeholder('—')->visibleFrom('md'),
                TextColumn::make('company.name')->label('Restaurant')->placeholder('—')->visibleFrom('lg'),
                TextColumn::make('context')
                    ->label('Details')
                    ->state(fn (SecurityEvent $record) => collect($record->context ?? [])->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? (is_bool($v) ? ($v ? 'yes' : 'no') : $v) : json_encode($v)))->implode(' · '))
                    ->placeholder('—')
                    ->wrap()
                    ->visibleFrom('lg'),
                TextColumn::make('user_agent')->label('Device')->limit(40)->tooltip(fn (SecurityEvent $record) => $record->user_agent)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('event')->label('What')->options(static::labels()),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListSecurityEvents::route('/')];
    }
}
