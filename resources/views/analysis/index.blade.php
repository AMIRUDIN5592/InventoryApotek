@php
    use App\Services\InventoryLabels as L;
    $title = ['min-max' => 'Min-Max Stock', 'rekomendasi' => 'Rekomendasi persediaan'][$mode];
    $description = [
        'min-max' => 'Tinjau posisi persediaan, batas stok, dan kuantitas usulan per obat.',
        'rekomendasi' => 'Prioritaskan tindak lanjut berdasarkan status Min-Max dan kebutuhan pengadaan.',
    ][$mode];
@endphp
<x-layout :title="$title" section="Analisis">
    <x-page-heading :title="$title" :description="$description">
        @can('analyze')<form method="post" action="{{ route('analysis.calculate') }}" data-busy>@csrf <button class="button primary"><x-icon name="refresh" :size="16"/> Hitung ulang</button></form>@endcan
    </x-page-heading>
    @if($run)
        <div class="snapshot-bar"><span><i @class(['dot', 'dot-warning' => $stale])></i>{{ $stale ? 'Snapshot historis atau perlu diperbarui' : 'Analisis terkini' }}</span><span>{{ $run->start_on->format('d/m/Y') }}–{{ $run->end_on->format('d/m/Y') }} · Dihitung {{ $run->completed_at->format('d/m/Y H:i') }} WIB · Parameter v{{ $run->parameter_id }}</span></div>
    @endif
    <section class="panel">
        <form class="filterbar" method="get">
            <label class="search-field">Pencarian<input type="search" name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama obat"></label>
            <label>Status stok<select name="status"><option value="">Semua status</option>@foreach(L::STOCK as $key => $name)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $name }}</option>@endforeach</select></label>
            <label class="filter-relation">Snapshot<select name="run" data-dt-reload-page><option value="">Terbaru</option>@foreach($runs as $option)<option value="{{ $option->id }}" @selected(request('run') == $option->id)>#{{ $option->id }} · {{ $option->end_on->format('d/m/Y') }}</option>@endforeach</select></label>
            <label>Urutkan<select name="order"><option value="priority">Prioritas</option><option value="qty" @selected(request('order') === 'qty')>Q terbesar</option><option value="name" @selected(request('order') === 'name')>Nama obat</option></select></label>
            <button class="button"><x-icon name="search" :size="15"/> Terapkan</button>
        </form>
        <div class="table-wrap"><table data-dt-server="{{ route('analysis.index', ['mode' => $mode]) }}" data-dt-total="{{ $totalCount }}" data-dt-filtered="{{ $entries->total() }}" data-dt-length="15"><thead><tr><th>Obat</th>
        <th class="numeric">AS</th><th class="numeric">OO</th><th class="numeric">IP</th><th class="numeric" data-orderable="false">SS</th><th class="numeric" data-orderable="false">MIN</th><th class="numeric" data-orderable="false">MAX</th><th class="numeric">Q</th><th>Status</th>
        @if($mode === 'rekomendasi')<th>Prioritas dan tindakan</th>@endif
        <th data-orderable="false"><span class="sr-only">Rincian</span></th></tr></thead><tbody>
        @foreach($entries as $entry)
            @php $mm = $entry->metrics['minmax']; @endphp
            <tr><td><a href="{{ route('analysis.show', $entry) }}"><strong>{{ $entry->medicine->name }}</strong></a><small>{{ $entry->medicine->code }} · {{ $entry->medicine->unit->name }}</small></td>
                @foreach([$entry->available,$entry->outstanding,$entry->position,$mm['ss'],$mm['min'],$mm['max'],$entry->recommended] as $qty)<td class="numeric">{{ L::number($qty) }}</td>@endforeach
                <td><x-badge :value="$entry->stock_status"/>@if($mode === 'min-max' && $mm['reason'])<small>{{ $mm['reason'] }}</small>@endif</td>
                @if($mode === 'rekomendasi')
                    <td><strong>{{ L::PRIORITY[$entry->priority] }}</strong><small>{{ $entry->metrics['decision']['reason'] }}</small></td>
                @endif
                <td><a class="icon-button" href="{{ route('analysis.show', $entry) }}" aria-label="Rincian {{ $entry->medicine->name }}"><x-icon name="chevron" :size="16"/></a></td>
            </tr>
        @endforeach
        </tbody></table></div>
        <div class="dt-laravel-pagination">{{ $entries->links() }}</div>
    </section>
</x-layout>
