{{-- Setup checklist on the dashboard (App\Filament\App\Widgets\SetupChecklist). Styles: public/css/roumdoul-backoffice.css (.ro-setup, .ro-step). --}}
<x-filament-widgets::widget>
    <section class="ro-setup" aria-label="Setup checklist">
        <div class="ro-setup-head">
            <div>
                <div class="ro-setup-title">Get ready to take QR orders</div>
                <div class="ro-setup-sub">Follow the steps in order. Each one opens the right screen.</div>
            </div>
            <div class="ro-setup-sub"><strong>{{ $done }} of {{ $total }}</strong> done</div>
        </div>

        <div class="ro-progress" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $done }}">
            <span style="width: {{ $total ? round($done * 100 / $total) : 0 }}%"></span>
        </div>

        <div class="ro-steps">
            @foreach ($steps as $i => $step)
                @php
                    $state = $step['done'] ? 'ro-step--done' : ($i === $next ? 'ro-step--next' : '');
                    $tag = $step['url'] && ! $step['done'] ? 'a' : 'div';
                @endphp
                <{{ $tag }} @if ($tag === 'a') href="{{ $step['url'] }}" wire:navigate @endif class="ro-step {{ $state }}">
                    <span class="ro-step-mark" aria-hidden="true">
                        @if ($step['done'])
                            {{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::Check) }}
                        @else
                            {{ $i + 1 }}
                        @endif
                    </span>
                    <span>
                        <span class="ro-step-name">{{ $step['name'] }}</span>
                        @if ($step['done'])
                            <span class="ro-sr-only">(done)</span>
                        @endif
                        <span class="ro-step-hint" style="display:block">{{ $step['hint'] }}</span>
                        @if ($tag === 'a')
                            <span class="ro-step-go">{{ $step['go'] }} &rarr;</span>
                        @endif
                    </span>
                </{{ $tag }}>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>
