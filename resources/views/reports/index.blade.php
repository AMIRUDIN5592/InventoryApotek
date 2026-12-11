@php use App\Http\Controllers\ReportController; @endphp
<x-layout title="Laporan persediaan" section="Analisis">
    <x-page-heading title="Laporan persediaan" description="Tinjau saldo, kartu stok, hasil analisis, dan dokumen operasional.">
        <button class="button" type="button" data-print>Cetak halaman</button>
        @can('export')<a id="report-csv" class="button primary" href="{{ route('reports.export', $filters) }}"><x-icon name="download" :size="17"/> Unduh CSV</a>@endcan
    </x-page-heading>
    <div class="stack">
        <section class="panel">
            <form class="filterbar" method="get" data-dt-full-reload>
                <label>Jenis laporan<select name="type">@foreach(ReportController::REPORTS as $key => $label)<option value="{{ $key }}" @selected($report === $key)>{{ $label }}</option>@endforeach</select></label>
                <label class="search-field">Obat<select name="medicine"><option value="">Semua obat</option>@foreach($medicines as $m)<option value="{{ $m->id }}" @selected(request('medicine') == $m->id)>{{ $m->name }} · {{ $m->code }}</option>@endforeach</select></label>
                @if($report === 'stock')<label>Saldo per tanggal<input type="date" name="as_of" max="{{ today()->toDateString() }}" value="{{ request('as_of', today()->toDateString()) }}"></label>@endif
                @if(in_array($report,['movement','opname'],true))<label>Dari tanggal<input type="date" name="from" value="{{ request('from') }}"></label><label>Sampai tanggal<input type="date" name="to" value="{{ request('to') }}"></label>@endif
                <button class="button"><x-icon name="search" :size="15"/> Tampilkan</button>
            </form>
            <div class="panel-heading"><div><h2>{{ ReportController::REPORTS[$report] }}</h2>
                <p>@if(config('inventory.simulation'))Data simulasi · @endif
                @if($run) Snapshot #{{ $run->id }} · {{ $run->start_on->format('d/m/Y') }}–{{ $run->end_on->format('d/m/Y') }} · {{ $run->completed_at->format('d/m/Y H:i') }} WIB
                @else Sumber ledger dan dokumen persediaan · {{ request('from', request('as_of', '')) ?: 'Seluruh tanggal' }} @if(request('to'))– {{ request('to') }}@endif · Ditampilkan {{ now()->format('d/m/Y H:i') }} WIB @endif</p>
            </div>@if($stale)<x-badge value="review" label="Snapshot perlu diperbarui"/>@endif</div>
            <div class="table-wrap"><table data-dt-server="{{ route('reports') }}" data-dt-export="report-csv" data-dt-total="{{ $totalCount }}" data-dt-filtered="{{ $page?->total() ?? 0 }}" data-dt-length="20"><thead><tr>@foreach($headers as $header)<th>{{ $header }}</th>@endforeach</tr></thead><tbody>
            @foreach($rows as $row)<tr>@foreach($row as $cell)<td @class(['numeric' => is_int($cell) || is_float($cell)])>{{ is_float($cell) ? \App\Services\InventoryLabels::number($cell, 2) : ($cell ?? '—') }}</td>@endforeach</tr>@endforeach
            </tbody></table></div><div class="dt-laravel-pagination">{{ $page?->links() }}</div>
        </section>
        @if($report === 'stock' && request('medicine'))
            @php $item = $medicines->firstWhere('id', request()->integer('medicine')); @endphp
            @if($item)
                <section class="panel panel-form no-print"><div class="panel-heading"><div><h2>Sumber histori {{ $item->name }}</h2><p>{{ $item->coverage_source ?? 'Cakupan belum disetujui. Rekonsiliasi saldo awal dengan stok fisik sebelum mengonfirmasi cakupan.' }}</p></div>
                @can('approve')@if(!$item->coverage_from)<a class="button" href="{{ route('inventory.form', ['type'=>'opening','medicine'=>$item->id]) }}">Catat saldo awal</a>@endif @endcan</div>
                @can('approve')<form class="panel-body" method="post" action="{{ route('medicine.coverage', $item) }}">@csrf
                    <div class="form-grid">
                        <label class="full">Sumber dan alasan<input name="source" maxlength="500" required value="{{ old('source') }}" placeholder="Nomor dokumen atau catatan rekonsiliasi"></label>
                        @if($item->coverage_from)
                            <label>Tanggal histori<input name="gap" type="date" required max="{{ today()->subDay()->toDateString() }}" value="{{ old('gap') }}"></label>
                            <label>Tindakan<select name="resolve"><option value="0">Tandai belum lengkap</option><option value="1">Tutup gap terverifikasi</option></select></label>
                        @else<p class="surface-text full">Cakupan prospektif berlaku sejak {{ today()->addDay()->format('d/m/Y') }}.</p>@endif
                    </div>
                    <div class="buttons"><button class="button primary">Simpan cakupan</button></div>
                </form>@endcan
                </section>
            @endif
        @endif
    </div>
</x-layout>
