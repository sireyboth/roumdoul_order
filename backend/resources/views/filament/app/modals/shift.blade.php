{{-- Shift view modal (ShiftResource::detail()). Facts, the four numbers that matter, then the cash statement and lists as tables. --}}
<div class="ro-detail">
    <x-ro.facts :items="$facts" />

    <x-ro.stats :items="$stats" />

    <div class="ro-detail-cols">
        <x-ro.data-table
            title="Cash drawer"
            :columns="[['label' => 'Line'], ['label' => 'Dollars', 'align' => 'end'], ['label' => 'Riel', 'align' => 'end']]"
            :rows="$drawer"
            :foot="$drawerFoot"
            :count="false"
        />

        <x-ro.data-table
            title="Takings by method"
            :columns="[['label' => 'Method'], ['label' => 'Payments', 'align' => 'end'], ['label' => 'Amount', 'align' => 'end']]"
            :rows="$methods"
            :foot="$methodsFoot"
            empty="No payments in this shift yet."
        />
    </div>

    <x-ro.data-table
        title="Cash in and out"
        :columns="[['label' => 'Time'], ['label' => 'Type'], ['label' => 'Reason'], ['label' => 'Amount', 'align' => 'end']]"
        :rows="$movements"
        empty="No cash taken in or out during this shift."
    />
</div>
