{{--
    The few numbers that matter, big and coloured, at the top of a detail modal.
    <x-ro.stats :items="[['label' => 'Expected in drawer', 'value' => '$62.00', 'sub' => '0៛'], ['label' => 'Difference', 'value' => '−$1.00', 'tone' => 'danger', 'sub' => 'Short']]" />
    tone: success | warning | danger | muted (optional). Styles: .ro-stats.
--}}
@props(['items' => []])

<div {{ $attributes->class('ro-stats') }}>
    @foreach ($items as $item)
        <div @class(['ro-stat', 'ro-tone-'.($item['tone'] ?? 'none')])>
            <div class="ro-stat-label">{{ $item['label'] }}</div>
            <div class="ro-stat-value">{{ $item['value'] }}</div>
            @if (filled($item['sub'] ?? null))
                <div class="ro-stat-sub">{{ $item['sub'] }}</div>
            @endif
        </div>
    @endforeach
</div>
