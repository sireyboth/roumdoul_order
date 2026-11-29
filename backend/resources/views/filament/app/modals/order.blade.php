{{-- Order view modal (OrderResource::detail()). Facts, any cancel reason or note, then the items as a table. --}}
<div class="ro-detail">
    <x-ro.facts :items="$facts" />

    @if (filled($cancelReason))
        <div class="ro-note ro-note--danger" role="note"><strong>Cancelled:</strong> {{ $cancelReason }}</div>
    @endif

    @if (filled($note))
        <div class="ro-note ro-note--info" role="note"><strong>Customer note:</strong> {{ $note }}</div>
    @endif

    <x-ro.data-table
        title="Items"
        :columns="[
            ['label' => 'Item'],
            ['label' => 'Choices', 'from' => 'md'],
            ['label' => 'Qty', 'align' => 'end'],
            ['label' => 'Each', 'align' => 'end', 'from' => 'sm'],
            ['label' => 'Amount', 'align' => 'end'],
        ]"
        :rows="$items"
        :foot="$itemsFoot"
        :per-page="10"
        empty="This order has no items."
    />
</div>
