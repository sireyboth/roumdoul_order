<x-filament-widgets::widget>
    @include('filament.app.stock.styles')
    <x-filament::section heading="Alerts" description="Expired or out of stock first. Days are set in Restaurant settings.">
        <div class="ro-tabs" role="tablist">
            @foreach ($levels as $level => $label)
                <button type="button" role="tab" class="ro-tab" aria-selected="{{ $tab === $level ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $level }}')">
                    {{ $label }} <span class="ro-count ro-count--{{ $level }}">{{ $counts[$level] }}</span>
                </button>
            @endforeach
        </div>

        @php $list = $alerts->where('level', $tab); @endphp
        @forelse ($list as $a)
            <div class="ro-alert">
                <span class="ro-dot ro-dot--{{ $a['level'] }}"></span>
                <div>
                    <div><strong>{{ $a['ingredient'] }}</strong> · {{ $a['title'] }} @if ($manyBranches)<span class="ro-stock-muted">· {{ $a['branch'] }}</span>@endif</div>
                    <div class="ro-stock-muted">{{ $a['text'] }}</div>
                </div>
            </div>
        @empty
            <div class="ro-empty">Nothing here. All good.</div>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
