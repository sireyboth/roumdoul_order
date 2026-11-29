<?php

namespace App\Filament\Shared;

use Filament\Actions\Action;
use Filament\FontProviders\GoogleFontProvider;
use Filament\Notifications\Livewire\Notifications;
use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\Support\View\Components\ModalComponent;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\HtmlString;

/**
 * One look and feel for both back offices (/app for restaurants, /admin for the Roumdoul team).
 *
 * - Colours, font, sidebar and keyboard search are set on the panel here.
 * - The visual theme is a plain CSS file (public/css/roumdoul-backoffice.css), so no Vite/Tailwind
 *   build is needed on the Windows dev PC or on Laravel Cloud.
 * - defaults() sets behaviour every screen shares: Save bar always visible in modals, short tables,
 *   toasts at the top of the screen like on the staff screens.
 */
final class BackOfficeLook
{
    /** The Roumdoul green used on the staff screens. */
    public const GREEN = '#0f7a5c';

    public static function panel(Panel $panel, string $primary = self::GREEN): Panel
    {
        return $panel
            ->colors([
                'primary' => self::palette($primary),
                'gray' => Color::Zinc,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
                'info' => Color::Sky,
            ])
            ->font(
                family: 'Kantumruy Pro',
                url: 'https://fonts.googleapis.com/css2?family=Kantumruy+Pro:wght@300..700&display=swap',
                provider: GoogleFontProvider::class,
            )
            ->sidebarWidth('16.5rem')
            ->collapsibleNavigationGroups()
            // Ctrl+K / Cmd+K jumps to search from anywhere.
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            // "You have unsaved changes" before leaving the page with a half-filled form.
            ->unsavedChangesAlerts()
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString(
                '<link rel="stylesheet" href="'.asset('css/roumdoul-backoffice.css').'?v='.@filemtime(public_path('css/roumdoul-backoffice.css')).'">',
            ))
            ->bootUsing(fn () => self::defaults());
    }

    /**
     * Shades of the brand colour with the brand itself at 600. Filament draws solid buttons with
     * shade 600 and white text only when that passes the contrast check; Color::hex() puts our
     * dark green near 700, so buttons came out pale mint with dark text. Shifting one step fixes it.
     *
     * @return array<int, string>
     */
    public static function palette(string $hex): array
    {
        $shades = Color::hex($hex);

        return [
            50 => $shades[50],
            100 => $shades[100],
            200 => $shades[200],
            300 => $shades[300],
            400 => $shades[500],
            500 => $shades[600],
            600 => $shades[700],
            700 => $shades[800],
            800 => $shades[900],
            900 => $shades[950],
            950 => $shades[950],
        ];
    }

    /** Behaviour shared by every screen. Safe to call more than once. */
    public static function defaults(): void
    {
        // Toasts appear at the top centre, where the eye already is (same as the staff screens).
        Notifications::alignment(Alignment::Center);
        Notifications::verticalAlignment(VerticalAlignment::Start);

        // A click beside a modal used to close it and throw the typed edits away without a word
        // (the unsaved-changes alert only covers leaving the page). Only Cancel / X close it now.
        ModalComponent::closedByClickingAway(false);

        // Long forms in modals: title and Save/Cancel stay in view while the middle scrolls.
        Action::configureUsing(fn (Action $action) => $action
            ->stickyModalHeader()
            ->stickyModalFooter());

        // Short pages fit on one screen; more rows are one tap away.
        Table::configureUsing(fn (Table $table) => $table
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(10));
    }
}
