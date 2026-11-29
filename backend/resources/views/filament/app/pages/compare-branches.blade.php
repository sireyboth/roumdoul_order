{{--
    "Compare branches" (App\Filament\App\Pages\CompareBranches). Data comes ready-made from CompareBranches::data().
    Styles: public/css/roumdoul-backoffice.css (.ro-compare*, .ro-heat*).
--}}
<div class="ro-compare">
    <div class="ro-compare-head">
        <div>
            <div class="ro-compare-range">{{ $range }}</div>
            <div class="ro-compare-sub">{{ $compared }}</div>
        </div>
        <div class="ro-compare-periods" role="group" aria-label="Period">
            @foreach ($periods as $value => $label)
                <button
                    type="button"
                    wire:click="setPeriod('{{ $value }}')"
                    @class(['ro-compare-period', 'is-active' => $value === $period])
                    aria-pressed="{{ $value === $period ? 'true' : 'false' }}"
                >{{ $label }}</button>
            @endforeach
        </div>
    </div>

    <x-ro.stats :items="$stats" />

    <x-ro.data-table
        title="Side by side"
        :columns="$columns"
        :rows="$rows"
        :foot="$foot"
        :count="false"
        :per-page="12"
        empty="No branches yet."
    />

    <div class="ro-compare-grid">
        @foreach ($best as $branch)
            <x-ro.data-table
                :title="'Best sellers · '.$branch['branch']"
                :columns="[['label' => '#'], ['label' => 'Item'], ['label' => 'Sold', 'align' => 'end'], ['label' => 'Sales', 'align' => 'end']]"
                :rows="$branch['rows']"
                :count="false"
                empty="Nothing sold in this period."
            />
        @endforeach
    </div>

    <section class="ro-heat-wrap" aria-label="Busy hours">
        <div class="ro-compare-title">Busy hours</div>
        <div class="ro-compare-sub">Orders by day and hour. Darker = busier, compared within each branch. Plan staff for the dark squares.</div>

        <div class="ro-compare-grid">
            @foreach ($heat['branches'] as $branch)
                <div class="ro-heat">
                    <div class="ro-heat-title">
                        {{ $branch['branch'] }}
                        @if ($branch['peak'])
                            <span class="ro-compare-sub">· busiest {{ $heat['days'][$branch['peak']['day']] }} {{ sprintf('%02d:00', $branch['peak']['hour']) }} ({{ $branch['peak']['count'] }} orders)</span>
                        @else
                            <span class="ro-compare-sub">· no orders yet</span>
                        @endif
                    </div>
                    <div class="ro-heat-scroll">
                        <table class="ro-heat-table">
                            <thead>
                                <tr>
                                    <th scope="col"><span class="ro-sr-only">Day</span></th>
                                    @foreach ($heat['hours'] as $hour)
                                        <th scope="col">{{ $hour }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($heat['days'] as $day => $dayLabel)
                                    <tr>
                                        <th scope="row">{{ $dayLabel }}</th>
                                        @foreach ($heat['hours'] as $hour)
                                            @php($cell = $branch['cells'][$day][$hour])
                                            <td class="ro-heat-l{{ $cell['level'] }}" title="{{ $dayLabel }} {{ sprintf('%02d:00', $hour) }}: {{ $cell['count'] }} orders">
                                                <span class="ro-sr-only">{{ $cell['count'] }}</span>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
</div>
