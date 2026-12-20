@php
    use App\Services\InventoryLabels as L;
    $sections = ['medicines' => 'Obat', 'categories' => 'Kategori', 'units' => 'Satuan', 'suppliers' => 'Distributor'];
@endphp
<x-layout title="Master data" section="Operasional">
    <x-page-heading title="Master data" description="Kelola identitas obat, kategori, satuan, distributor/supplier, harga beli & jual, stok awal, serta batas minimum dan maksimum.">
        @can('master')<a class="button primary" href="{{ route('master.form', $section) }}"><x-icon name="plus" :size="17"/> Tambah {{ strtolower($sections[$section]) }}</a>@endcan
    </x-page-heading>
    <section class="panel">
        <nav class="tabs" aria-label="Jenis master">@foreach($sections as $key => $title)<a href="{{ route('master.index', ['section' => $key]) }}" @if($key === $section) aria-current="page" @endif>{{ $title }}</a>@endforeach</nav>
        <form class="filterbar" method="get" action="{{ route('master.index') }}">
            <input type="hidden" name="section" value="{{ $section }}">
            <label class="search-field">Pencarian<input type="search" name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama"></label>
            @if($section === 'medicines')
                <label class="filter-relation">Kategori obat<select name="category_id"><option value="">Semua kategori</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>@endforeach</select></label>
                <label class="filter-relation">Distributor/supplier utama<select name="supplier_id"><option value="">Semua distributor</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(request('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
            @endif
            <label>{{ $section === 'medicines' ? 'Status obat' : 'Status' }}<select name="active"><option value="">Semua status</option><option value="1" @selected(request('active') === '1')>Aktif</option><option value="0" @selected(request('active') === '0')>Nonaktif</option></select></label>
            <button class="button"><x-icon name="search" :size="15"/> Terapkan</button>
        </form>
        <div class="table-wrap"><table data-dt-server="{{ route('master.index') }}" data-dt-total="{{ $totalCount }}" data-dt-filtered="{{ $entries->total() }}" data-dt-length="15"><thead><tr>
            <th>{{ $section === 'medicines' ? 'Kode obat' : 'Kode' }}</th>
            <th>{{ $section === 'medicines' ? 'Nama obat' : 'Nama' }}</th>
            @if($section === 'medicines')
                <th>Kategori obat</th>
                <th>Satuan obat</th>
                <th>Distributor/supplier utama</th>
                <th class="numeric">Harga beli</th>
                <th class="numeric">Harga jual</th>
                <th class="numeric">Stok awal</th>
                <th class="numeric" data-orderable="false">Stok min / maks</th>
            @elseif($section === 'suppliers')
                <th>Kontak bisnis</th>
            @endif
            <th>{{ $section === 'medicines' ? 'Status obat' : 'Status' }}</th>
            <th data-orderable="false" data-cell-class="nowrap">Aksi</th>
        </tr></thead><tbody>
        @foreach($entries as $entry)
            <tr>
                <td>{{ $entry->code }}</td>
                <td><strong>{{ $entry->name }}</strong>@if($section === 'medicines')<small>{{ collect([$entry->strength, $entry->form])->filter()->join(' · ') }}</small>@endif</td>
                @if($section === 'medicines')
                    @php $mm = $minMaxByMedicine->get($entry->id, ['min' => null, 'max' => null]); @endphp
                    <td>{{ $entry->category->name }}</td>
                    <td>{{ $entry->unit->name }}</td>
                    <td>{{ $entry->supplier?->name ?? '—' }}</td>
                    <td class="numeric">{{ L::currency($entry->purchase_price) }}</td>
                    <td class="numeric">{{ L::currency($entry->selling_price) }}</td>
                    <td class="numeric">{{ L::number($entry->initial_stock ?? 0) }}<small>Fisik: {{ L::number($entry->physical ?? 0) }} {{ $entry->unit->name }}</small></td>
                    <td class="numeric">{{ L::number($mm['min']) }} / {{ L::number($mm['max']) }}</td>
                @elseif($section === 'suppliers')
                    <td>{{ $entry->contact ?? '—' }}</td>
                @endif
                <td><x-badge :value="$entry->active ? 'eligible' : 'muted'" :label="$entry->active ? 'Aktif' : 'Nonaktif'"/></td>
                <td class="nowrap">
                    @can('master')<a class="text-link" href="{{ route('master.form', [$section, $entry->id]) }}">Ubah</a>@endcan
                    @if($section === 'medicines') <a class="text-link" href="{{ route('reports', ['medicine' => $entry->id]) }}">Stok</a>@endif
                </td>
            </tr>
        @endforeach
        </tbody></table></div>
        <div class="dt-laravel-pagination">{{ $entries->links() }}</div>
    </section>
</x-layout>
