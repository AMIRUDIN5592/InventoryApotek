@php use App\Services\InventoryLabels as L; @endphp
<x-layout title="Purchase order" section="Operasional">
    <x-page-heading title="Purchase order" description="Kelola persetujuan, pesanan aktif, dan estimasi penerimaan.">
        @can('draft')<a class="button primary" href="{{ route('purchase.form') }}"><x-icon name="plus" :size="17"/> Buat pesanan</a>@endcan
    </x-page-heading>
    <section class="panel">
        <form class="filterbar" method="get">
            <label class="search-field">Nomor PO<input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nomor pesanan"></label>
            <label class="filter-relation">Distributor<select name="supplier_id"><option value="">Semua distributor</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(request('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
            <label>Status<select name="status"><option value="">Semua status</option>@foreach(L::ORDER as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select></label>
            <button class="button"><x-icon name="search" :size="15"/> Terapkan</button>
        </form>
        <div class="table-wrap"><table data-dt-server="{{ route('purchase.index') }}" data-dt-total="{{ $totalCount }}" data-dt-filtered="{{ $orders->total() }}" data-dt-length="15"><thead><tr><th>Nomor PO</th><th>Distributor</th><th>ETA</th><th class="numeric">Baris obat</th><th>Status</th></tr></thead><tbody>
            @foreach($orders as $order)<tr><td><a href="{{ route('purchase.show', $order) }}"><strong>{{ $order->number }}</strong></a></td><td>{{ $order->supplier->name }}</td><td>{{ $order->eta?->format('d/m/Y') ?? '—' }} @if($order->eta?->isBefore(today()) && in_array($order->status, ['sent','partial'], true))<small><x-badge value="critical" label="Terlambat"/></small>@endif</td><td class="numeric">{{ $order->lines_count }}</td><td><x-badge :value="$order->status"/></td></tr>@endforeach
        </tbody></table></div><div class="dt-laravel-pagination">{{ $orders->links() }}</div>
    </section>
</x-layout>
