{{--
    Short facts in one compact strip (who, when, where) instead of a tall list of label/value pairs.
    <x-ro.facts :items="[['label' => 'Branch', 'value' => 'BKK1'], ['label' => 'Status', 'value' => 'Open', 'badge' => 'warning'], ['label' => 'Opened', 'value' => '25 Nov 22:51', 'sub' => 'Demo Owner']]" />
    Items with an empty value are skipped. Styles: .ro-facts in public/css/roumdoul-backoffice.css.
--}}
@props(['items' => []])

<dl {{ $attributes->class('ro-facts') }}>
    @foreach ($items as $item)
        @continue(blank($item['value'] ?? null))
        <div class="ro-fact">
            <dt>{{ $item['label'] }}</dt>
            <dd>
                @if (! empty($item['badge']))
                    <x-filament::badge :color="$item['badge']">{{ $item['value'] }}</x-filament::badge>
                @else
                    {{ $item['value'] }}
                @endif
                @if (filled($item['sub'] ?? null))
                    <span class="ro-fact-sub">{{ $item['sub'] }}</span>
                @endif
            </dd>
        </div>
    @endforeach
</dl>
