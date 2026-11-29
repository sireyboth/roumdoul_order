<?php

namespace App\Filament\App\Pages\Tenancy;

use App\Enums\Feature;
use App\Filament\Shared\Locked;
use App\Support\FeatureGate;
use App\Support\MenuAccess;
use App\Support\MenuLanguages;
use App\Support\Uploads;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class EditCompanyProfile extends EditTenantProfile
{
    /** Name, logo, KHQR, languages: the whole restaurant's, so the owner's only. */
    public static function canView(Model $tenant): bool
    {
        return MenuAccess::isOwner();
    }

    public static function getLabel(): string
    {
        return 'Restaurant settings';
    }

    public function form(Schema $schema): Schema
    {
        // Four tabs instead of one long page. A tab with an error opens by itself on Save.
        return $schema->components([
            Tabs::make('settings')
                ->columnSpanFull()
                ->persistTabInQueryString('tab')
                ->tabs([
                    Tab::make('Profile')
                        ->icon(Heroicon::OutlinedBuildingStorefront)
                        ->columns(['default' => 1, 'md' => 2])
                        ->schema([
                            TextInput::make('name')->required()->maxLength(120),
                            TextInput::make('phone')->tel()->maxLength(30),
                            TextInput::make('contact_telegram')
                                ->label('Your Telegram')
                                ->placeholder('@username or phone')
                                ->helperText('So the Roumdoul team can reach you about your plan and payments.')
                                ->maxLength(64),
                            TextInput::make('email')->email()->maxLength(255),
                            TextInput::make('tagline')
                                ->label('Short description')
                                ->placeholder('e.g. Coffee & brunch in BKK1')
                                ->maxLength(120),
                            Locked::callout(Feature::Feedback),
                            TextInput::make('google_review_url')
                                ->disabled(fn () => ! FeatureGate::allows(Feature::Feedback))
                                ->label('Google review link')
                                ->url()
                                ->maxLength(500)
                                ->placeholder('https://g.page/r/.../review')
                                ->helperText('Happy guests (4–5 stars) are asked to review you on Google. In Google Business Profile, tap "Ask for reviews" and copy the link.')
                                ->columnSpanFull(),
                        ]),
                    Tab::make('Menu languages')
                        ->icon(Heroicon::OutlinedLanguage)
                        ->columns(['default' => 1, 'md' => 2])
                        ->schema([
                            Select::make('main_language')
                                ->label('Main language')
                                ->options(MenuLanguages::LABELS)
                                ->required()
                                ->selectablePlaceholder(false)
                                ->helperText('Every menu name needs this one. Guests see it when a name has no translation.'),
                            CheckboxList::make('more_languages')
                                ->label('Also write the menu in')
                                ->options(MenuLanguages::LABELS)
                                ->columns(3)
                                ->helperText('Guests pick their language on the menu. Each name gets an extra box for these. Ticking the main language here changes nothing.'),
                        ]),
                    Tab::make('Pictures')
                        ->icon(Heroicon::OutlinedPhoto)
                        ->columns(['default' => 1, 'md' => 3])
                        ->schema([
                            FileUpload::make('logo_path')
                                ->label('Logo')
                                ->helperText('Shown at the top of your customer menu.')
                                ->image()
                                ->disk(Uploads::disk())
                                ->directory('logos')
                                ->maxSize(2048),
                            FileUpload::make('cover_path')
                                ->label('Cover photo')
                                ->helperText('A wide photo of your shop or food, shown behind your name on the menu.')
                                ->image()
                                ->disk(Uploads::disk())
                                ->directory('covers')
                                ->maxSize(4096),
                            FileUpload::make('khqr_image_path')
                                ->label('KHQR code (picture)')
                                ->helperText('The KHQR your bank gave the shop. It is printed on bills so customers can scan and pay.')
                                ->image()
                                ->disk(Uploads::disk())
                                ->directory('khqr')
                                ->maxSize(2048),
                        ]),
                    Tab::make('Money & tax')
                        ->icon(Heroicon::OutlinedBanknotes)
                        ->columns(['default' => 1, 'md' => 2])
                        ->schema([
                            Text::make('Prices on the menu are entered in this currency. Riel amounts are shown next to dollar totals.')->color('gray')->columnSpanFull(),
                            Select::make('currency')
                                ->options(['USD' => 'US Dollar ($)', 'KHR' => 'Khmer Riel (៛)'])
                                ->required()
                                ->helperText('Changing this does not convert existing prices.'),
                            TextInput::make('khr_per_usd')
                                ->label('Exchange rate (៛ per $1)')
                                ->numeric()
                                ->integer()
                                ->minValue(1000)
                                ->maxValue(10000)
                                ->required(),
                            TextInput::make('vat_bp')
                                ->label('VAT %')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(30)
                                ->step(0.01)
                                ->suffix('%')
                                ->formatStateUsing(fn ($state) => $state !== null ? $state / 100 : 0)
                                ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100)),
                            TextInput::make('service_charge_bp')
                                ->label('Service charge %')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(30)
                                ->step(0.01)
                                ->suffix('%')
                                ->formatStateUsing(fn ($state) => $state !== null ? $state / 100 : 0)
                                ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100)),
                            Toggle::make('prices_include_vat')
                                ->label('Menu prices already include VAT'),
                        ]),
                    Tab::make('Alerts')
                        ->icon(Heroicon::OutlinedBellAlert)
                        ->schema([
                            Section::make('Telegram')
                                ->compact()
                                ->schema([
                                    Locked::callout(Feature::Telegram),
                                    Group::make()->disabled(fn () => ! FeatureGate::allows(Feature::Telegram))->schema([
                                        TextInput::make('telegram_chat_id')
                                            ->label('Telegram chat ID')
                                            ->helperText('Where new orders and daily sales are sent (Step 1).')
                                            ->maxLength(64),
                                    ]),
                                ]),
                            Section::make('Stock alerts')
                                ->description('High = expired or out of stock. Medium and Low warn before a use-by date.')
                                ->compact()
                                ->schema([
                                    Locked::callout(Feature::Inventory),
                                    Group::make()->disabled(fn () => ! FeatureGate::allows(Feature::Inventory))->columns(['default' => 1, 'md' => 2])->schema([
                                        TextInput::make('stock_warn_days')
                                            ->label('"Medium" when it expires within')
                                            ->numeric()->integer()->minValue(1)->maxValue(60)->default(3)->suffix('days')->required(),
                                        TextInput::make('stock_notice_days')
                                            ->label('"Low" when it expires within')
                                            ->numeric()->integer()->minValue(1)->maxValue(90)->default(7)->suffix('days')->required()
                                            ->gte('stock_warn_days'),
                                    ]),
                                ]),
                        ]),
                ]),
        ]);
    }

    /** `languages` is one list (first = main); the form shows it as main + extras. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $languages = MenuLanguages::clean($data['languages'] ?? null);
        $data['main_language'] = $languages[0];
        $data['more_languages'] = array_slice($languages, 1);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $main = $data['main_language'] ?? MenuLanguages::DEFAULT[0];
        $data['languages'] = MenuLanguages::clean([$main, ...($data['more_languages'] ?? [])]);
        unset($data['main_language'], $data['more_languages']);

        return $data;
    }
}
