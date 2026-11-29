@php
    /** Top of every back-office page: plan payment due soon, or late (read-only). */
    $company = \App\Support\Tenant::current();
    $late = $company?->overdueInvoice();
    $due = $late ? null : $company?->planInvoices()->pending()->where('kind', '!=', 'upgrade')->orderBy('due_at')->first();
    $isOwner = $company && auth()->user()?->roleIn($company) === \App\Enums\StaffRole::Owner;
    $url = $isOwner ? \App\Filament\App\Pages\YourPlan::getUrl() : null;
@endphp

@if ($late || $due)
    {{-- Styles: .ro-banner in public/css/roumdoul-backoffice.css (follows light/dark). --}}
    <div class="ro-banner-wrap">
        <div class="ro-banner {{ $late ? 'ro-banner--danger' : 'ro-banner--warning' }}" role="{{ $late ? 'alert' : 'status' }}">
            {{ \Filament\Support\generate_icon_html($late ? \Filament\Support\Icons\Heroicon::OutlinedLockClosed : \Filament\Support\Icons\Heroicon::OutlinedClock) }}
            <div>
                @if ($late)
                    <strong>Read-only: your plan payment of {{ $late->amount() }} was due {{ $late->due_at->format('j M Y') }}.</strong>
                    Nothing can be changed here until it is paid. Orders and staff screens still work.
                @else
                    <strong>Plan payment of {{ $due->amount() }} due {{ $due->due_at->format('j M Y') }}.</strong>
                    @if ($due->proof_sent_at)
                        Thank you, we are checking your payment.
                    @else
                        Please pay to keep everything running.
                    @endif
                @endif

                @if ($url)
                    <div><a href="{{ $url }}" wire:navigate>Pay on "Your plan"</a></div>
                @elseif ($late)
                    Please ask the owner to pay.
                @endif
            </div>
        </div>
    </div>
@endif
