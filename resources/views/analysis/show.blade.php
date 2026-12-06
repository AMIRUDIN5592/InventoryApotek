@php
    use App\Services\InventoryLabels as L;
    $mm = $result->metrics['minmax']; $fsn = $result->metrics['fsn']; $lt = $result->metrics['lead'];
    $parameter = $result->run->parameter;
@endphp
<x-layout title="Rincian analisis" section="Analisis">
    <x-page-heading :title="$result->medicine->name" :description="$result->medicine->code.' · '.$result->medicine->unit->name.' · Snapshot #'.$result->analysis_run_id">
        <a class="button" href="{{ route('analysis.index', ['mode'=>'rekomendasi']) }}">Rekomendasi</a>
        <a class="button" href="{{ route('batches', ['medicine'=>$result->medicine_id]) }}">Lihat batch</a>
        @can('approve')@if($current && $result->recommended > 0)<a class="button primary" href="{{ route('purchase.form', ['result' => $result->id]) }}"><x-icon name="plus" :size="16"/> Draft PO</a>@endif @endcan
    </x-page-heading>
    <div class="snapshot-bar"><span><i @class(['dot','dot-warning'=>!$current])></i>{{ $current ? 'Snapshot item terkini' : 'Snapshot historis atau perlu diperbarui' }}</span><span>{{ $result->run->start_on->format('d/m/Y') }}–{{ $result->run->end_on->format('d/m/Y') }} · Parameter v{{ $parameter->id }} · {{ $result->metrics['formula'] }}</span></div>
    <div class="stack">
        <div class="split">
            <section class="panel">
                <div class="panel-heading"><div><h2>Min-Max Stock</h2><p>Satuan dasar {{ $result->medicine->unit->name }}</p></div><x-badge :value="$result->stock_status"/></div>
                <div class="panel-body">
                    @if($mm['reason'])<div class="notice warn">{{ $mm['reason'] }}</div>@endif
                    <dl class="summary-grid">
                        @foreach(['AS'=>$result->available, 'OO'=>$result->outstanding, 'RS'=>$result->metrics['rs'], 'IP'=>$result->position, 'Q'=>$result->recommended, 'n hari'=>$mm['n'], 'ADU'=>L::number($mm['adu'], 3), 'MDU'=>$mm['mdu'], 'LT hari'=>L::number($lt['display'], 3)] as $key => $value)<div><dt>{{ $key }}</dt><dd>{{ $value ?? '—' }}</dd></div>@endforeach
                    </dl>
                    <p class="surface-text spaced">Sumber LT: {{ $lt['source'] }} @if($lt['samples']) · {{ $lt['samples'] }} penerimaan @endif</p>
                </div>
                <div class="table-wrap"><table data-dt-client="compact"><thead><tr><th>Batas</th><th>Rumus</th><th class="numeric">Mentah</th><th class="numeric">Operasional</th></tr></thead><tbody>
                    @foreach(['ss'=>['SS','(MDU − ADU) × LT'], 'min'=>['MIN','MDU × LT'], 'max'=>['MAX','MIN + ADU × R']] as $key => [$name,$formula])
                        <tr><td>{{ $name }}</td><td>{{ $formula }}</td><td class="numeric">{{ L::number($mm['raw'][$key], 6) }}</td><td class="numeric">{{ L::number($mm[$key]) }}</td></tr>
                    @endforeach
                </tbody></table></div>
                <div class="panel-body"><p class="formula">IP = AS + OO − RS · Q = max(0, MAX − IP) jika IP ≤ MIN · R = {{ $parameter->review_days ?: 'LT' }}</p>
                    <p class="surface-text spaced">DOS {{ L::number($mm['dos'], 2) }} hari · SSP {{ L::number($mm['ssp'], 2) }}% · OP {{ L::number($mm['op'], 2) }}%</p>
                </div>
            </section>
            <section class="panel">
                <div class="panel-heading"><div><h2>FSN Analysis</h2><p>Frekuensi hari pengeluaran</p></div><x-badge :value="$result->fsn"/></div>
                <div class="panel-body">
                    @if($fsn['reason'])<div class="notice warn">{{ $fsn['reason'] }}</div>@endif
                    <dl class="summary-grid">
                        @foreach(['Hari tersedia (H)' => $fsn['h'], 'Hari pengeluaran (F)' => $fsn['f'], 'Periode (T)' => $fsn['t'], 'FR' => $fsn['fr'] === null ? null : L::number($fsn['fr'], 2).'%', 'Hari tanpa stok' => $result->metrics['no_stock_days'], 'DNM hari' => $result->metrics['dnm'], 'Pengeluaran terakhir' => $result->metrics['last_issue']] as $key => $value)<div><dt>{{ $key }}</dt><dd>{{ $value ?? '—' }}</dd></div>@endforeach
                    </dl>
                    <p class="formula spaced">FR = F ÷ H × 100% · Fast ≥ {{ L::number($parameter->fast_threshold, 2) }}% · H minimum {{ $parameter->minimum_available }} hari</p>
                </div>
                <div class="panel-foot"><a href="{{ route('analysis.sensitivity') }}">Uji sensitivitas <x-icon name="arrow" :size="15"/></a></div>
            </section>
        </div>
        <div class="split">
            <section class="panel">
                <div class="panel-heading"><div><h2>Tindak lanjut</h2><p>{{ L::PRIORITY[$result->priority] }} · {{ $result->metrics['decision']['reason'] }}</p></div></div>
                @if($result->actions->isNotEmpty())<div class="table-wrap"><table data-dt-client="compact"><thead><tr><th>Waktu</th><th>Tindakan</th><th>Catatan</th></tr></thead><tbody>@foreach($result->actions as $action)<tr><td>{{ $action->created_at->format('d/m/Y H:i') }}<small>{{ $action->user->name }}</small></td><td>{{ L::label($action->action) }}</td><td>{{ $action->reason }}</td></tr>@endforeach</tbody></table></div>@endif
                @can('approve')<form class="panel-body" method="post" action="{{ route('analysis.recommendation', $result) }}">@csrf
                    <div class="form-grid"><label>Tindakan<select name="action"><option value="reviewed">Tandai telah ditinjau</option><option value="deferred">Tunda tindak lanjut</option><option value="other">Catat tindakan lain</option></select></label><label class="full">Alasan<textarea name="reason" maxlength="500" required>{{ old('reason') }}</textarea></label></div>
                    <div class="buttons spaced"><button class="button primary">Simpan tindak lanjut</button></div>
                </form>@endcan
            </section>
            <section class="panel"><div class="panel-heading"><div><h2>PO aktif saat ini</h2><p>Sisa penerimaan dan estimasi tiba</p></div></div>
                @if($orders->isEmpty())<x-empty title="Tidak ada pesanan aktif" icon="cart"/>
                @else<div class="table-wrap"><table data-dt-client="compact"><thead><tr><th>Pesanan</th><th>ETA</th><th class="numeric">Sisa</th></tr></thead><tbody>@foreach($orders as $line)<tr><td><a href="{{ route('purchase.show', $line->purchaseOrder) }}">{{ $line->purchaseOrder->number }}</a><small>{{ $line->purchaseOrder->supplier->name }}</small></td><td>{{ $line->purchaseOrder->eta?->format('d/m/Y') ?? '—' }}</td><td class="numeric">{{ $line->quantity - $line->received }}</td></tr>@endforeach</tbody></table></div>@endif
            </section>
        </div>
        <details class="panel disclosure"><summary>Data sumber per hari</summary>
            <div class="table-wrap"><table data-dt-client="full" data-dt-length="15"><thead><tr><th>Tanggal</th><th class="numeric">AS awal</th><th class="numeric">AS akhir</th><th>Tersedia intrahari</th><th class="numeric">Pengeluaran layanan</th><th>Kelengkapan</th></tr></thead><tbody>
                @foreach(array_reverse($result->days, true) as $date => $day)<tr><td>{{ $date }}</td><td class="numeric">{{ $day['opening'] }}</td><td class="numeric">{{ $day['closing'] }}</td><td>{{ $day['available'] ? 'Ya' : 'Tidak' }}</td><td class="numeric">{{ $day['issue'] }}</td><td>{{ $day['valid'] ? 'Valid' : 'Belum valid' }}</td></tr>@endforeach
            </tbody></table></div>
        </details>
    </div>
</x-layout>
