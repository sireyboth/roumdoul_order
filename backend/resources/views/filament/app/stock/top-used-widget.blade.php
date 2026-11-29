<x-filament-widgets::widget>
    @include('filament.app.stock.styles')
    @php $max = max(1, collect($rows)->max('value') ?? 1); @endphp
    <x-filament::section heading="Most used ({{ $label }})" description="Compared with the same number of days before.">
        <div class="ro-stock-scroll">
            <table class="ro-stock-table">
                <thead><tr><th>Item</th><th class="num">Used</th><th class="num">Cost</th><th class="num">Before</th><th class="num">Change</th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        @php $pct = $r['value_prev'] > 0 ? (int) round(($r['value'] - $r['value_prev']) * 100 / $r['value_prev']) : null; @endphp
                        <tr>
                            <td style="min-width:10rem">{{ $r['name'] }}<div class="ro-bar"><span style="width: {{ (int) round($r['value'] * 100 / $max) }}%"></span></div></td>
                            <td class="num">{{ $r['used_text'] }}</td>
                            <td class="num">{{ \App\Support\Money::format($r['value'], $currency) }}</td>
                            <td class="num ro-stock-muted">{{ \App\Support\Money::format($r['value_prev'], $currency) }}</td>
                            <td class="num {{ $pct === null ? 'ro-stock-muted' : ($pct > 0 ? 'ro-stock-minus' : 'ro-stock-plus') }}">{{ $pct === null ? 'new' : ($pct >= 0 ? '+' : '').$pct.'%' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="ro-empty">No sales with recipes in this period yet. Add recipes to your menu items.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
