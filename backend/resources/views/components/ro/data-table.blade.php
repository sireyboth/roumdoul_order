{{--
    A real table for lists inside a modal: header, right-aligned numbers, an optional totals row.
    Long lists (more rows than $perPage) get a search box and pages, so the modal never grows tall.

    <x-ro.data-table
        title="Cash in and out"
        :columns="[['label' => 'Time'], ['label' => 'Reason'], ['label' => 'Amount', 'align' => 'end']]"
        :rows="[[ '14:02', ['text' => 'Ice delivery', 'sub' => 'Cashier'], ['text' => '−$15.00', 'tone' => 'danger'] ]]"
        :foot="['Total', '', '−$15.00']"
        empty="No cash in or out in this shift."
    />

    A cell is a string, or ['text' => ..., 'sub' => second line, 'badge' => colour, 'tone' => success|warning|danger|muted, 'strong' => true].
    A column may set 'align' => 'end' and 'from' => 'sm'|'md' (hidden on smaller screens).
    :count="false" hides the row count next to the title (e.g. for a fixed statement).
    Paging and search run in the browser (Alpine), so they need no server round trip. Styles: .ro-dt*.
--}}
@props([
    'title' => null,
    'columns' => [],
    'rows' => [],
    'foot' => null,
    'empty' => 'Nothing yet.',
    'perPage' => 8,
    'count' => true,
])

@php
    $text = fn ($cell) => is_array($cell) ? trim(($cell['text'] ?? '').' '.($cell['sub'] ?? '')) : (string) $cell;
    $long = count($rows) > $perPage;
    $cellClass = fn (int $i) => collect([
        ($columns[$i]['align'] ?? null) === 'end' ? 'ro-dt-end' : null,
        isset($columns[$i]['from']) ? 'ro-dt-from-'.$columns[$i]['from'] : null,
    ])->filter()->implode(' ');
@endphp

<section
    {{ $attributes->class('ro-dt') }}
    @if ($long)
        x-data="{
            q: '',
            page: 1,
            per: {{ (int) $perPage }},
            total: {{ count($rows) }},
            all() { return [...this.$refs.body.querySelectorAll('tr[data-row]')] },
            pages() { return Math.max(1, Math.ceil(this.total / this.per)) },
            apply() {
                const q = this.q.trim().toLowerCase()
                const hits = this.all().filter((row) => ! q || row.dataset.search.includes(q))
                this.total = hits.length
                if (this.page > this.pages()) this.page = this.pages()
                this.all().forEach((row) => (row.hidden = true))
                hits.slice((this.page - 1) * this.per, this.page * this.per).forEach((row) => (row.hidden = false))
            },
        }"
        x-init="apply(); $watch('q', () => { page = 1; apply() }); $watch('page', () => apply())"
    @endif
>
    @if ($title || $long)
        <header class="ro-dt-head">
            @if ($title)
                <h3 class="ro-dt-title">{{ $title }} @if ($count)<span class="ro-dt-count">{{ count($rows) }}</span>@endif</h3>
            @endif
            @if ($long)
                <input type="search" x-model.debounce.150ms="q" class="ro-dt-search" placeholder="Search" aria-label="Search {{ $title }}">
            @endif
        </header>
    @endif

    <div class="ro-dt-scroll">
        <table class="ro-dt-table">
            <thead>
                <tr>
                    @foreach ($columns as $i => $column)
                        <th class="{{ $cellClass($i) }}" scope="col">{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody x-ref="body">
                @forelse ($rows as $row)
                    <tr data-row data-search="{{ mb_strtolower(collect($row)->map($text)->implode(' ')) }}">
                        @foreach ($row as $i => $cell)
                            @php($cell = is_array($cell) ? $cell : ['text' => $cell])
                            <td @class([$cellClass($i), 'ro-tone-'.($cell['tone'] ?? 'none'), 'ro-dt-strong' => $cell['strong'] ?? false])>
                                @if (! empty($cell['badge']))
                                    <x-filament::badge :color="$cell['badge']">{{ $cell['text'] }}</x-filament::badge>
                                @else
                                    {{ $cell['text'] ?? '' }}
                                @endif
                                @if (filled($cell['sub'] ?? null))
                                    <span class="ro-dt-sub">{{ $cell['sub'] }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ max(1, count($columns)) }}" class="ro-dt-empty">{{ $empty }}</td>
                    </tr>
                @endforelse
            </tbody>
            @if ($foot && count($rows))
                <tfoot>
                    <tr>
                        @foreach ($foot as $i => $cell)
                            @php($cell = is_array($cell) ? $cell : ['text' => $cell])
                            <td @class([$cellClass($i), 'ro-tone-'.($cell['tone'] ?? 'none')])>{{ $cell['text'] ?? '' }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    @if ($long)
        <footer class="ro-dt-pager">
            <span x-text="total ? `${(page - 1) * per + 1}–${Math.min(page * per, total)} of ${total}` : 'No match'"></span>
            <span class="ro-dt-pager-btns">
                <button type="button" x-on:click="page--" x-bind:disabled="page <= 1" aria-label="Previous page">&lsaquo;</button>
                <span x-text="`${page} / ${pages()}`"></span>
                <button type="button" x-on:click="page++" x-bind:disabled="page >= pages()" aria-label="Next page">&rsaquo;</button>
            </span>
        </footer>
    @endif
</section>
