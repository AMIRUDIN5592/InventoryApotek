@php use App\Services\InventoryLabels as L; $preview = $movement->draft['preview'] ?? []; @endphp
<x-layout title="Detail mutasi" section="Mutasi stok">
    <x-page-heading :title="$movement->reference" :description="L::label($movement->type).' · '.$movement->user->name">
        <x-badge :value="$movement->status"/><a class="button" href="{{ route('inventory.index') }}">Kembali</a>
    </x-page-heading>
    <div class="stack">
        <section class="panel">
            <div class="panel-heading"><h2>Rincian dokumen</h2></div>
            <div class="panel-body"><dl class="summary-grid">
                <div><dt>Jenis</dt><dd>{{ L::label($movement->type) }}</dd></div><div><dt>Distributor</dt><dd>{{ $movement->supplier?->name ?? '—' }}</dd></div>
                <div><dt>Tanggal dokumen</dt><dd>{{ $movement->draft['document_on'] ?? '—' }}</dd></div>
                <div><dt>Waktu posting</dt><dd>{{ $movement->occurred_at?->format('d/m/Y H:i') ?? '—' }}</dd></div><div><dt>Alasan</dt><dd>{{ $movement->reason ?? '—' }}</dd></div>
                @if($movement->original)<div><dt>Dokumen asal</dt><dd><a href="{{ route('inventory.show', $movement->original) }}">{{ $movement->original->reference }}</a></dd></div>@endif
                @if($movement->reversal)<div><dt>Pembalikan</dt><dd><a href="{{ route('inventory.show', $movement->reversal) }}">{{ $movement->reversal->reference }}</a></dd></div>@endif
            </dl></div>
        </section>
        @if($movement->status === 'draft')
            @php
                $poRemaining = $poLine ? ($poLine->quantity - $poLine->received) : null;
                $exceedsPo = $poRemaining !== null && ($preview['quantity'] ?? 0) > $poRemaining;
            @endphp
            <section class="panel">
                <div class="panel-heading"><div><h2>Pratinjau {{ $movement->type === 'issue' ? 'alokasi FEFO' : 'kuantitas' }}</h2><p>{{ $medicine?->name }} · {{ L::number($preview['quantity'] ?? null) }} {{ $medicine?->unit->name }} ({{ L::number($movement->draft['quantity'] ?? null) }} × faktor {{ $preview['factor'] ?? '—' }})</p></div></div>
                @if($poLine)
                    <div class="panel-body">
                        <div @class(['live-hint', 'is-error' => $exceedsPo, 'is-good' => !$exceedsPo])>
                            <strong>PO terkait: <a href="{{ route('purchase.show', $poLine->purchaseOrder) }}">{{ $poLine->purchaseOrder->number }}</a></strong>
                            · Sisa pesanan saat ini: <strong>{{ L::number($poRemaining) }} {{ $medicine?->unit->name }}</strong>.
                            @if($exceedsPo)
                                Jumlah pada draft ini (<strong>{{ L::number($preview['quantity']) }} {{ $medicine?->unit->name }}</strong>) melebihi sisa pesanan. Klik <strong>Ubah isian</strong> untuk memperbaiki satuan atau jumlahnya.
                            @endif
                        </div>
                    </div>
                @endif
                @if(!empty($preview['allocations']))
                    <div class="table-wrap"><table data-dt-client="compact"><thead><tr><th>Batch</th><th>Kedaluwarsa</th><th class="numeric">Jumlah</th></tr></thead><tbody>
                    @foreach($preview['allocations'] as $batch)<tr><td>{{ $batch['number'] }}</td><td>{{ $batch['expires_on'] }}</td><td class="numeric">{{ $batch['quantity'] }}</td></tr>@endforeach
                    </tbody></table></div>
                @elseif($movement->draft['batch_number'] ?? null)
                    <div class="panel-body surface-text">Batch {{ $movement->draft['batch_number'] }} · kedaluwarsa {{ $movement->draft['expires_on'] }}</div>
                @endif
                @if(auth()->id() === $movement->user_id || auth()->user()->can('approve'))
                    @can('draft')
                    <form class="panel-body buttons" method="post" action="{{ route('inventory.transition', $movement) }}" data-busy>
                        @csrf
                        <input name="draft_version" type="hidden" value="{{ $movement->draft['version'] ?? $movement->token }}">
                        @if(!$exceedsPo && auth()->user()->can(in_array($movement->type, ['receipt', 'issue'], true) && ($movement->draft['eligibility'] ?? null) !== 'quarantine' ? 'operate' : 'approve'))
                            <button class="button primary" name="action" value="post"><x-icon name="check" :size="16"/> Konfirmasi dan posting</button>
                        @endif
                        <a class="button" href="{{ route('inventory.form', ['from_draft' => $movement->id]) }}">Ubah isian</a>
                        <button class="button" name="action" value="refresh">Perbarui pratinjau</button>
                        <button class="button danger" name="action" value="cancel" data-confirm="Batalkan draft mutasi ini?">Batalkan draft</button>
                    </form>
                    @endcan
                @endif
            </section>
        @elseif($movement->status === 'posted')
            <section class="panel">
                <div class="panel-heading"><h2>Ledger batch</h2></div>
                @if($movement->lines->isEmpty())<x-empty title="Tidak ada perubahan saldo"/>
                @else <div class="table-wrap"><table data-dt-client="full" data-dt-length="15"><thead><tr><th>Obat / batch</th><th>Unit input</th><th class="numeric">Sebelum</th><th class="numeric">Mutasi</th><th class="numeric">Sesudah</th></tr></thead><tbody>
                @foreach($movement->lines as $line)<tr><td><strong>{{ $line->medicine->name }}</strong><small><a href="{{ route('batch.show', $line->batch) }}">{{ $line->batch->number }}</a></small></td><td>{{ $line->unit->name }} × {{ $line->factor }}</td><td class="numeric">{{ L::number($line->balance_before) }}</td><td class="numeric">{{ $line->delta > 0 ? '+' : '' }}{{ L::number($line->delta) }}</td><td class="numeric">{{ L::number($line->balance_after) }}</td></tr>@endforeach
                </tbody></table></div>@endif
            </section>
            @can('approve')
                @if(!$movement->reversal && $movement->type !== 'reversal' && $movement->lines->isNotEmpty())
                    <section class="panel panel-form"><div class="panel-heading"><div><h2>Pembalikan transaksi</h2><p>Saldo dikoreksi melalui dokumen baru dengan referensi ke transaksi asal.</p></div></div>
                        <form class="panel-body" method="post" action="{{ route('inventory.transition', $movement) }}">@csrf
                            <input type="hidden" name="action" value="reverse"><label class="field">Alasan pembalikan<textarea name="reason" required maxlength="500">{{ old('reason') }}</textarea></label>
                            <div class="buttons"><button class="button danger" data-confirm="Yakin membalikkan transaksi ini? Saldo batch akan dikoreksi lewat dokumen pembalikan baru.">Posting pembalikan</button></div>
                        </form>
                    </section>
                @endif
            @endcan
        @endif
    </div>
</x-layout>
