<?php

namespace App\Filament\App\Resources\Feedback;

use App\Filament\App\Resources\Feedback\Pages\ListFeedback;
use App\Models\Feedback;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Stars and comments guests leave after paying, read-only. Low ratings also go to Telegram. */
class FeedbackResource extends Resource
{
    protected static ?string $model = Feedback::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Guest feedback';

    protected static ?string $modelLabel = 'feedback';

    protected static ?string $pluralModelLabel = 'guest feedback';

    protected static ?string $slug = 'feedback';

    /** Managers see only their own branches; owners see all (BranchScope). */
    public static function getEloquentQuery(): Builder
    {
        return BranchScope::apply(parent::getEloquentQuery(), 'branch_id');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function stars(int $rating): string
    {
        return str_repeat('★', $rating).str_repeat('☆', 5 - $rating);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedStar)
            ->emptyStateHeading('No feedback yet')
            ->emptyStateDescription('After paying, guests who ordered on their phone are asked for stars and a comment. Their answers show here.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch', 'table', 'bill']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('d M H:i')->sortable(),
                TextColumn::make('rating')
                    ->label('Stars')
                    ->formatStateUsing(fn (int $state) => self::stars($state))
                    ->color(fn (int $state) => match (true) {
                        $state <= 2 => 'danger',
                        $state === 3 => 'warning',
                        default => 'success',
                    })
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('comment')->placeholder('No comment')->wrap()->limit(160)->searchable(),
                TextColumn::make('table.name')->label('Table')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('bill.number')->label('Bill')->prefix('#')->visibleFrom('lg'),
                TextColumn::make('branch.name')->label('Branch')->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('rating')
                    ->label('Stars')
                    ->options(['low' => '1–3 stars (unhappy)', 'high' => '4–5 stars (happy)'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'low' => $query->where('rating', '<=', Feedback::LOW),
                        'high' => $query->where('rating', '>', Feedback::LOW),
                        default => $query,
                    }),
                SelectFilter::make('branch')->relationship('branch', 'name', fn (Builder $query) => BranchScope::branches($query)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFeedback::route('/'),
        ];
    }
}
