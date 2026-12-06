@php
    use App\Services\InventoryLabels as L;
    $urgent = $counts->get('stockout', 0) + $counts->get('critical', 0) + $counts->get('low', 0);
    $classified = $distribution->get('fast', 0) + $distribution->get('slow', 0) + $distribution->get('nonmoving', 0);
    $fastAngle = $classified ? $distribution->get('fast', 0) / $classified * 100 : 0;
    $slowAngle = $classified ? ($distribution->get('slow', 0) + $distribution->get('fast', 0)) / $classified * 100 : 0;
    $peak = max(4, (int) ceil(max(array_merge(array_column($weekly, 'in'), array_column($weekly, 'out'))) / 4) * 4);
    $displayDate = today()->locale('id')->translatedFormat('d F Y');
    $tiles = [
        ['pill','teal', 'Obat aktif', $items, 'Lihat master obat', route('master.index')],
        ['alert','rose', 'Stok perlu tindakan', $urgent, 'Kosong, kritis, dan rendah', route('alerts', ['kind' => 'stock', 'group' => 'urgent'])],
        ['layers','indigo', 'Stok berlebih', $counts->get('overstock', 0), 'Di atas batas maksimum', route('analysis.index', ['mode' => 'min-max', 'status' => 'overstock'])],
        ['clock','amber', 'Peringatan kedaluwarsa', $expiryCount, 'Batch dengan saldo fisik', route('alerts', ['kind' => 'expiry', 'group' => 'expiring'])],
    ];
@endphp
<x-layout title="Dashboard" section="Ringkasan">
    <div class="date-context"><x-icon name="calendar" :size="16"/> {{ $displayDate }}</div>
    <x-page-heading title="Dashboard Persediaan" description="Pantau kondisi stok, penggunaan obat, dan prioritas tindak lanjut.">
        @can('analyze')<form method="post" action="{{ route('analysis.calculate') }}" data-busy>@csrf <button class="button"><x-icon name="refresh" :size="16"/> Hitung ulang</button></form>@endcan
        @can('operate')<a class="button primary" href="{{ route('inventory.form') }}"><x-icon name="plus" :size="18"/> Catat mutasi</a>@endcan
    </x-page-heading>
    @if($run)
        <div class="snapshot-bar">
            <span><span @class(['dot', 'dot-warning' => $stale])></span>{{ $stale ? 'Snapshot perlu diperbarui' : 'Analisis terkini' }}</span>
            <span>{{ $run->start_on->format('d/m/Y') }} – {{ $run->end_on->format('d/m/Y') }} · Dihitung {{ $run->completed_at->format('d/m/Y H:i') }} WIB</span>
        </div>
    @else
        <div class="snapshot-bar"><span><span class="dot dot-warning"></span>Belum ada snapshot analisis</span><span>Jalankan perhitungan setelah data persediaan siap.</span></div>
    @endif
    <div class="metric-grid">
        @foreach($tiles as [$icon, $tone, $label, $value, $detail, $url])
            <a class="metric" href="{{ $url }}">
                <div class="metric-top"><span class="metric-icon {{ $tone }}"><x-icon :name="$icon" :size="19"/></span><span class="metric-link"><x-icon name="diagonal" :size="16"/></span></div>
                <span class="metric-label">{{ $label }}</span>
                <strong>{{ L::number($value) }}</strong>
                <small>{{ $detail }}</small>
            </a>
        @endforeach
    </div>
    <div class="overview-grid">
        <section class="panel">
            <div class="panel-heading"><div><h2>Aktivitas mutasi</h2><p>Jumlah dokumen obat masuk dan keluar</p></div><span class="period-pill"><x-icon name="calendar" :size="15"/> 7 hari terakhir</span></div>
            <div class="chart-legend"><span><i class="chart-dot teal-dot"></i>Obat masuk</span><span><i class="chart-dot blue-dot"></i>Obat keluar</span></div>
            <div class="chart-body" role="img" aria-label="Jumlah dokumen mutasi. {{ collect($weekly)->map(fn ($d) => $d['date'].': '.$d['in'].' masuk, '.$d['out'].' keluar')->join('; ') }}">
                <div class="chart-axis" aria-hidden="true">@for($tick = 4; $tick >= 0; $tick--)<span>{{ $peak * $tick / 4 }}</span>@endfor</div>
                <div class="chart-series" aria-hidden="true">
                    @foreach($weekly as $day)
                        <div class="chart-day">
                            <div class="bars"><i class="bar teal-bar" style="--height:{{ $day['in'] / $peak * 100 }}%" title="{{ $day['in'] }} masuk"></i><i class="bar blue-bar" style="--height:{{ $day['out'] / $peak * 100 }}%" title="{{ $day['out'] }} keluar"></i></div>
                            <span>{{ $day['day'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
        <section class="panel distribution">
            <div class="panel-heading"><div><h2>Distribusi FSN</h2><p>Klasifikasi berdasarkan hari pengeluaran</p></div><a class="icon-button" href="{{ route('analysis.index', ['mode' => 'fsn']) }}" aria-label="Buka FSN"><x-icon name="diagonal" :size="18"/></a></div>
            <div class="distribution-body">
                <div @class(['donut', 'donut-empty' => !$classified]) style="--f:{{ $fastAngle }}%;--s:{{ $slowAngle }}%">
                    <div><strong>{{ L::number($classified) }}</strong><small>Terkategori</small></div>
                </div>
                <div class="dist-legend">
                    @foreach(['fast'=>'Fast','slow'=>'Slow','nonmoving'=>'Non-Moving'] as $key => $name)
                        <a href="{{ route('analysis.index', ['mode' => 'fsn', 'fsn' => $key]) }}"><i class="dist-dot {{ $key }}"></i><span>{{ $name }}</span><b>{{ $distribution->get($key, 0) }}</b><small>{{ $classified ? L::number($distribution->get($key, 0) / $classified * 100) : 0 }}%</small></a>
                    @endforeach
                    <a class="dist-unclassified" href="{{ route('analysis.index', ['mode' => 'fsn', 'fsn' => 'unclassified']) }}"><i class="dist-dot unclassified"></i><span>Unclassified</span><b>{{ $distribution->get('unclassified', 0) }}</b><small>—</small></a>
                </div>
            </div>
            <div class="panel-foot">
                <a href="{{ route('alerts', ['kind' => 'quality']) }}">{{ $reviewCount }} item perlu tinjauan data <x-icon name="arrow" :size="15"/></a>
            </div>
        </section>
    </div>
    <div class="overview-grid dashboard-bottom">
        <section class="panel">
            <div class="panel-heading"><div><h2>Prioritas tindak lanjut</h2><p>Gabungan status Min-Max dan kategori FSN</p></div><a class="text-link" href="{{ route('analysis.index', ['mode' => 'rekomendasi']) }}">Lihat semua <x-icon name="arrow" :size="16"/></a></div>
            @if($attention->isEmpty())
                <x-empty title="Belum ada prioritas aktif" description="Hasil analisis akan muncul setelah perhitungan." icon="spark"/>
            @else
                <div class="table-wrap"><table data-dt-client="compact"><thead><tr><th>Obat</th><th>Status stok</th><th>FSN</th><th class="numeric">Q usulan</th><th data-orderable="false"><span class="sr-only">Rincian</span></th></tr></thead><tbody>
                    @foreach($attention as $entry)
                        <tr><td><strong>{{ $entry->medicine->name }}</strong><small>{{ $entry->medicine->code }} · {{ $entry->medicine->strength ?: $entry->medicine->form }}</small></td>
                            <td><x-badge :value="$entry->stock_status"/></td><td><x-badge :value="$entry->fsn"/></td>
                            <td class="numeric"><strong>{{ L::number($entry->recommended) }}</strong>@if($entry->recommended !== null)<small>{{ $entry->medicine->unit->name }}</small>@endif</td>
                            <td><a class="icon-button" href="{{ route('analysis.show', $entry) }}" aria-label="Rincian {{ $entry->medicine->name }}"><x-icon name="chevron" :size="17"/></a></td></tr>
                    @endforeach
                </tbody></table></div>
            @endif
        </section>
        <section class="panel">
            <div class="panel-heading"><div><h2>Batch perlu diperiksa</h2><p>Berdasarkan tingkat kedaluwarsa</p></div><a class="icon-button" href="{{ route('batches') }}" aria-label="Daftar batch"><x-icon name="diagonal" :size="18"/></a></div>
            @forelse($warnings as $alert)
                <a class="warning-row" href="{{ route('batch.show', $alert->batch) }}">
                    <span class="metric-icon amber"><x-icon name="clock" :size="17"/></span>
                    <span><strong>{{ $alert->medicine->name }}</strong><small>{{ $alert->message }}</small></span>
                    <x-badge :value="$alert->severity" :label="L::DTE[$alert->severity]"/>
                </a>
            @empty
                <x-empty title="Tidak ada batch berisiko" icon="check"/>
            @endforelse
            <div class="panel-foot"><a href="{{ route('purchase.index') }}">{{ $poCount }} pesanan aktif <x-icon name="arrow" :size="15"/></a></div>
        </section>
    </div>
</x-layout>
