@php
    use App\Services\InventoryLabels as L;
    $title = ['min-max' => 'Min-Max Stock', 'fsn' => 'FSN Analysis', 'rekomendasi' => 'Rekomendasi persediaan'][$mode];
    $description = [
        'min-max' => 'Tinjau posisi persediaan, batas stok, dan kuantitas usulan per obat.',
        'fsn' => 'Klasifikasi pergerakan berdasarkan frekuensi hari pengeluaran terhadap hari tersedia.',
        'rekomendasi' => 'Prioritaskan tindak lanjut berdasarkan status Min-Max dan kategori FSN.',
    ][$mode];
@endphp
<x-layout :title="$title" section="Analisis">
    <x-page-heading :title="$title" :description="$description">
        @if($mode === 'fsn')<a class="button" href="{{ route('analysis.sensitivity') }}">Uji sensitivitas</a>@endif
        @can('analyze')<form method="post" action="{{ route('analysis.calculate') }}" data-busy>@csrf <button class="button primary"><x-icon name="refresh" :size="16"/> Hitung ulang</button></form>@endcan
    </x-page-heading>
    @if($run)
        <div class="snapshot-bar"><span><i @class(['dot', 'dot-warning' => $stale])></i>{{ $stale ? 'Snapshot historis atau perlu diperbarui' : 'Analisis terkini' }}</span><span>{{ $run->start_on->format('d/m/Y') }}–{{ $run->end_on->format('d/m/Y') }} · Dihitung {{ $run->completed_at->format('d/m/Y H:i') }} WIB · Parameter v{{ $run->parameter_id }}</span></div>
    @endif
    @if($mode === 'fsn' && $run)
        <div class="metric-grid">@foreach(L::FSN as $key => $name)<a class="metric" href="{{ route('analysis.index', ['mode' => $mode, 'run' => $run->id, 'fsn' => $key]) }}"><span class="metric-label">{{ $name }}</span><strong>{{ $distribution->get($key, 0) }}</strong><small>item dalam snapshot</small></a>@endforeach</div>
    @endif
    <section class="panel">
        <form class="filterbar" method="get">
            <label class="search-field">Pencarian<input type="search" name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama obat"></label>
            @if($mode !== 'fsn')<label>Status stok<select name="status"><option value="">Semua status</option>@foreach(L::STOCK as $key => $name)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $name }}</option>@endforeach</select></label>@endif
            @if($mode !== 'min-max')<label>Kategori FSN<select name="fsn"><option value="">Semua kategori</option>@foreach(L::FSN as $key => $name)<option value="{{ $key }}" @selected(request('fsn') === $key)>{{ $name }}</option>@endforeach</select></label>@endif
            <label class="filter-relation">Snapshot<select name="run" data-dt-reload-page><option value="">Terbaru</option>@foreach($runs as $option)<option value="{{ $option->id }}" @selected(request('run') == $option->id)>#{{ $option->id }} · {{ $option->end_on->format('d/m/Y') }}</option>@endforeach</select></label>
            <label>Urutkan<select name="order"><option value="priority">Prioritas</option><option value="qty" @selected(request('order') === 'qty')>Q terbesar</option><option value="name" @selected(request('order') === 'name')>Nama obat</option></select></label>
            <button class="button"><x-icon name="search" :size="15"/> Terapkan</button>
        </form>
        <div class="table-wrap"><table data-dt-server="{{ route('analysis.index', ['mode' => $mode]) }}" data-dt-total="{{ $totalCount }}" data-dt-filtered="{{ $entries->total() }}" data-dt-length="15"><thead><tr><th>Obat</th>
        @if($mode !== 'fsn')<th class="numeric">AS</th><th class="numeric">OO</th><th class="numeric">IP</th><th class="numeric" data-orderable="false">SS</th><th class="numeric" data-orderable="false">MIN</th><th class="numeric" data-orderable="false">MAX</th><th class="numeric">Q</th><th>Status</th>@endif
        @if($mode === 'fsn')<th class="numeric" data-orderable="false">H</th><th class="numeric" data-orderable="false">F</th><th class="numeric" data-orderable="false">FR</th><th class="numeric" data-orderable="false">DNM</th><th>Kategori</th><th data-orderable="false">Alasan / kualitas</th>
        @elseif($mode === 'rekomendasi')<th>FSN</th><th>Prioritas dan tindakan</th>@endif
        <th data-orderable="false"><span class="sr-only">Rincian</span></th></tr></thead><tbody>
        @foreach($entries as $entry)
            @php $mm = $entry->metrics['minmax']; $fsn = $entry->metrics['fsn']; @endphp
            <tr><td><a href="{{ route('analysis.show', $entry) }}"><strong>{{ $entry->medicine->name }}</strong></a><small>{{ $entry->medicine->code }} · {{ $entry->medicine->unit->name }}</small></td>
                @if($mode !== 'fsn')
                    @foreach([$entry->available,$entry->outstanding,$entry->position,$mm['ss'],$mm['min'],$mm['max'],$entry->recommended] as $qty)<td class="numeric">{{ L::number($qty) }}</td>@endforeach
                    <td><x-badge :value="$entry->stock_status"/>@if($mode === 'min-max' && $mm['reason'])<small>{{ $mm['reason'] }}</small>@endif</td>
                @endif
                @if($mode === 'fsn')
                    <td class="numeric">{{ $fsn['h'] }}</td><td class="numeric">{{ $fsn['f'] }}</td><td class="numeric">{{ $fsn['fr'] === null ? '—' : L::number($fsn['fr'], 2).'%' }}</td><td class="numeric">{{ L::number($entry->metrics['dnm']) }}</td><td><x-badge :value="$entry->fsn"/></td><td>{{ $fsn['reason'] ?? 'Lengkap' }}</td>
                @elseif($mode === 'rekomendasi')
                    <td><x-badge :value="$entry->fsn"/><small>FR {{ $fsn['fr'] === null ? '—' : L::number($fsn['fr'], 2).'%' }}</small></td><td><strong>{{ L::PRIORITY[$entry->priority] }}</strong><small>{{ $entry->metrics['decision']['reason'] }}</small></td>
                @endif
                <td><a class="icon-button" href="{{ route('analysis.show', $entry) }}" aria-label="Rincian {{ $entry->medicine->name }}"><x-icon name="chevron" :size="16"/></a></td>
            </tr>
        @endforeach
        </tbody></table></div>
        <div class="dt-laravel-pagination">{{ $entries->links() }}</div>
    </section>
</x-layout>
