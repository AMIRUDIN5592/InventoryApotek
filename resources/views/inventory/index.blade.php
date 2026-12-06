@php use App\Services\InventoryLabels as L; @endphp
<x-layout title="Mutasi stok" section="Operasional">
    <x-page-heading title="Mutasi stok" description="Telusuri penerimaan, pengeluaran FEFO, saldo awal, dan koreksi persediaan.">
        @can('draft')<a class="button primary" href="{{ route('inventory.form') }}"><x-icon name="plus" :size="17"/> Catat mutasi</a>@endcan
    </x-page-heading>
    <section class="panel">
        <form class="filterbar" method="get">
            <label class="search-field">Referensi<input name="q" type="search" value="{{ request('q') }}" placeholder="Cari nomor dokumen"></label>
            <label>Jenis<select name="type"><option value="">Semua jenis</option>@foreach(L::TYPES as $key => $label)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label class="filter-relation">Obat<select name="medicine"><option value="">Semua obat</option>@foreach($medicines as $medicine)<option value="{{ $medicine->id }}" @selected(request('medicine') == $medicine->id)>{{ $medicine->name }} · {{ $medicine->code }}</option>@endforeach</select></label>
            <label class="filter-relation">Distributor<select name="supplier_id"><option value="">Semua distributor</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(request('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
            <label>Dari tanggal<input name="from" type="date" value="{{ request('from') }}"></label>
            <label>Sampai tanggal<input name="to" type="date" value="{{ request('to') }}"></label>
            <button class="button"><x-icon name="search" :size="15"/> Terapkan</button>
        </form>
        <div class="table-wrap"><table data-dt-server="{{ route('inventory.index') }}" data-dt-total="{{ $totalCount }}" data-dt-filtered="{{ $entries->total() }}" data-dt-length="15"><thead><tr><th>Referensi</th><th>Jenis</th><th data-cell-class="nowrap">Waktu posting</th><th>Distributor</th><th>Petugas</th><th>Status</th><th class="numeric">Baris</th></tr></thead><tbody>
        @foreach($entries as $entry)<tr><td><a href="{{ route('inventory.show', $entry) }}"><strong>{{ $entry->reference }}</strong></a></td><td>{{ L::label($entry->type) }}</td><td class="nowrap">{{ $entry->occurred_at?->format('d/m/Y H:i') ?? '—' }}</td><td>{{ $entry->supplier?->name ?? '—' }}</td><td>{{ $entry->user->name }}</td><td><x-badge :value="$entry->status"/></td><td class="numeric">{{ $entry->lines_count }}</td></tr>@endforeach
        </tbody></table></div><div class="dt-laravel-pagination">{{ $entries->links() }}</div>
    </section>
</x-layout>
