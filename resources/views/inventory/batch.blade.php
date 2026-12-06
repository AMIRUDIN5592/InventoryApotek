@php use App\Services\InventoryLabels as L; $dte = (int) today()->diffInDays($batch->expires_on, false); @endphp
<x-layout title="Detail batch" section="Batch & kedaluwarsa">
    <x-page-heading :title="$batch->number" :description="$batch->medicine->name.' · '.$batch->medicine->code"><a class="button" href="{{ route('batches') }}">Daftar batch</a></x-page-heading>
    <div class="split">
        <div class="stack">
            <section class="panel"><div class="panel-heading"><h2>Kartu stok batch</h2></div>
                <div class="panel-body"><dl class="summary-grid"><div><dt>Saldo fisik</dt><dd>{{ L::number($batch->balance) }} {{ $batch->medicine->unit->name }}</dd></div><div><dt>Kedaluwarsa</dt><dd>{{ $batch->expires_on->format('d/m/Y') }}</dd></div><div><dt>DTE</dt><dd>{{ $dte }} hari</dd></div><div><dt>Kelayakan</dt><dd><x-badge :value="$batch->status"/></dd></div></dl></div>
                <div class="table-wrap"><table data-dt-server="{{ route('batch.show', $batch) }}" data-dt-total="{{ $totalLines }}" data-dt-filtered="{{ $lines->total() }}" data-dt-length="15"><thead><tr><th>Dokumen</th><th data-orderable="false">Jenis</th><th class="numeric">Sebelum</th><th class="numeric">Mutasi</th><th class="numeric">Sesudah</th></tr></thead><tbody>
                    @foreach($lines as $line)<tr><td><a href="{{ route('inventory.show', $line->movement) }}"><strong>{{ $line->movement->reference }}</strong></a><small>{{ $line->movement->occurred_at->format('d/m/Y H:i') }}</small></td><td>{{ L::label($line->movement->type) }}</td><td class="numeric">{{ L::number($line->balance_before) }}</td><td class="numeric">{{ L::number($line->delta) }}</td><td class="numeric">{{ L::number($line->balance_after) }}</td></tr>@endforeach
                </tbody></table></div><div class="dt-laravel-pagination">{{ $lines->links() }}</div>
            </section>
            <section class="panel"><div class="panel-heading"><h2>Riwayat kelayakan</h2></div>
                @if($events->isEmpty())<x-empty title="Belum ada perubahan status"/>
                @else<div class="table-wrap"><table data-dt-client="compact"><thead><tr><th>Efektif</th><th>Status</th><th>Alasan</th></tr></thead><tbody>@foreach($events as $event)<tr><td>{{ substr($event->effective_at, 0, 16) }}</td><td><x-badge :value="$event->status"/></td><td>{{ $event->reason }}</td></tr>@endforeach</tbody></table></div>@endif
            </section>
        </div>
        @can('approve')
            <section class="panel panel-form"><div class="panel-heading"><div><h2>Ubah kelayakan</h2><p>FEFO memblokir batch yang tidak layak dan batch dengan DTE ≤ 0.</p></div></div>
                <form class="panel-body" method="post" action="{{ route('batch.status', $batch) }}">@csrf
                    <div class="form-grid"><label class="full">Status<select name="status">@foreach(L::BATCH as $key => $label)<option value="{{ $key }}" @selected(old('status', $batch->status) === $key)>{{ $label }}</option>@endforeach</select></label>
                    <label class="full">Alasan<textarea name="reason" maxlength="500" required>{{ old('reason') }}</textarea></label></div>
                    <div class="buttons"><button class="button primary">Perbarui status</button></div>
                </form>
            </section>
        @endcan
    </div>
</x-layout>
