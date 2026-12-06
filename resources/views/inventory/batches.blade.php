@php use App\Services\InventoryLabels as L; use App\Services\InventoryRules as R; @endphp
<x-layout title="Batch & kedaluwarsa" section="Operasional">
    <x-page-heading title="Batch & kedaluwarsa" description="Pantau saldo fisik, kelayakan, dan sisa hari sebelum kedaluwarsa."/>
    <section class="panel">
        <form method="get" class="filterbar">
            <label class="search-field">Pencarian<input type="search" name="q" value="{{ request('q') }}" placeholder="Cari obat atau nomor batch"></label>
            <label class="filter-relation">Obat<select name="medicine"><option value="">Semua obat</option>@foreach($medicines as $medicine)<option value="{{ $medicine->id }}" @selected(request('medicine') == $medicine->id)>{{ $medicine->name }} · {{ $medicine->code }}</option>@endforeach</select></label>
            <label>Kelayakan<select name="status"><option value="">Semua status</option>@foreach(L::BATCH as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select></label>
            <button class="button"><x-icon name="search" :size="15"/> Terapkan</button>
        </form>
        <div class="table-wrap"><table data-dt-server="{{ route('batches') }}" data-dt-total="{{ $totalCount }}" data-dt-filtered="{{ $batches->total() }}" data-dt-length="15"><thead><tr><th>Batch</th><th>Obat</th><th data-cell-class="nowrap">Kedaluwarsa</th><th class="numeric">DTE</th><th class="numeric">Saldo fisik</th><th>Kelayakan</th><th>Masa berlaku</th></tr></thead><tbody>
        @foreach($batches as $batch)
            @php $dte = (int) today()->diffInDays($batch->expires_on, false); $severity = R::dte($dte, $parameter->dte_critical, $parameter->dte_high, $parameter->dte_early); @endphp
            <tr><td><a href="{{ route('batch.show', $batch) }}"><strong>{{ $batch->number }}</strong></a></td><td>{{ $batch->medicine->name }}<small>{{ $batch->medicine->code }}</small></td>
                <td class="nowrap">{{ $batch->expires_on->format('d/m/Y') }}</td><td class="numeric">{{ $dte }} hari</td><td class="numeric">{{ L::number($batch->balance) }}<small>{{ $batch->medicine->unit->name }}</small></td>
                <td><x-badge :value="$batch->status"/></td><td><x-badge :value="$severity" :label="L::DTE[$severity]"/></td></tr>
        @endforeach
        </tbody></table></div><div class="dt-laravel-pagination">{{ $batches->links() }}</div>
    </section>
</x-layout>
