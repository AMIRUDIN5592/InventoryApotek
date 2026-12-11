@php
    use App\Services\InventoryLabels as L;
    $types = auth()->user()->can('operate') ? ['receipt','issue','return','damage','disposal'] : ['return','damage','disposal'];
    if(auth()->user()->can('approve')) $types[] = 'opening';
    $unitsByMedicine = $medicines->flatMap(fn ($m) => collect([$m->unit_id])->merge($m->conversions->pluck('id'))->map(fn ($unit) => ['unit' => $unit, 'medicine' => $m->id]))->groupBy('unit');
    $medicineMeta = $medicines->mapWithKeys(function ($m) {
        $factors = [$m->unit_id => 1];
        foreach ($m->conversions as $conv) {
            $factors[$conv->id] = (int) $conv->pivot->factor;
        }
        return [$m->id => [
            'name' => $m->name,
            'baseUnitId' => $m->unit_id,
            'baseUnit' => $m->unit->name,
            'available' => (int) ($m->available_stock ?? 0),
            'factors' => $factors,
        ]];
    });
    $selectedType = old('type', $prefill['type'] ?? request('type', $types[0]));
    $selectedMedicine = old('medicine_id', $prefill['medicine_id'] ?? request('medicine'));
    $selectedUnit = old('unit_id', $prefill['unit_id'] ?? request('unit'));
    $selectedSupplier = old('supplier_id', $prefill['supplier_id'] ?? request('supplier'));
    $selectedPoLine = old('purchase_line_id', $prefill['purchase_line_id'] ?? request('line'));
    $selectedQty = old('quantity', $prefill['quantity'] ?? '');
    $selectedBatch = old('batch_id', $prefill['batch_id'] ?? '');
    $selectedBatchNum = old('batch_number', $prefill['batch_number'] ?? '');
    $selectedExpires = old('expires_on', $prefill['expires_on'] ?? '');
    $selectedEligibility = old('eligibility', $prefill['eligibility'] ?? 'eligible');
    $selectedRef = old('reference', $prefill['reference'] ?? '');
    $selectedReason = old('reason', $prefill['reason'] ?? '');
    $selectedDocOn = old('document_on', $prefill['document_on'] ?? today()->toDateString());
@endphp
<x-layout :title="$editing ? 'Ubah draft mutasi' : 'Catat mutasi'" section="Mutasi stok">
    <x-page-heading :title="$editing ? 'Ubah draft mutasi' : 'Catat mutasi'" description="Konversi satuan, sisa PO, dan kecukupan stok dihitung otomatis saat Anda mengisi formulir.">
        <a class="button" href="{{ $editing ? route('inventory.show', $editing) : route('inventory.index') }}">Kembali</a>
    </x-page-heading>
    <section class="panel panel-form">
        <div class="panel-heading"><h2>Rincian transaksi</h2></div>
        <form class="panel-body" method="post" action="{{ $editing ? route('inventory.update-draft', $editing) : route('inventory.draft') }}" data-movement data-medicine-meta='@json($medicineMeta)' data-tomorrow="{{ today()->addDay()->toDateString() }}" data-busy>
            @csrf
            @if($editing)
                @method('PATCH')
                <input name="draft_version" type="hidden" value="{{ old('draft_version', $editing->draft['version'] ?? $editing->token) }}">
            @else
                <input name="token" type="hidden" value="{{ old('token', $token) }}">
            @endif
            <div class="live-hint" data-movement-summary hidden></div>
            <div class="form-grid">
                <label>Jenis mutasi<select name="type" required>@foreach($types as $type)<option value="{{ $type }}" @selected($selectedType === $type)>{{ L::label($type) }}</option>@endforeach</select></label>
                <label>Referensi dokumen
                    <span class="input-with-action">
                        <input name="reference" maxlength="100" required value="{{ $selectedRef }}" placeholder="Nomor faktur atau dokumen internal">
                        <button type="button" class="button subtle small-btn" data-gen-ref title="Buat nomor referensi otomatis">Auto</button>
                    </span>
                </label>
                <label>Tanggal dokumen<input type="date" name="document_on" max="{{ today()->toDateString() }}" value="{{ $selectedDocOn }}"><span class="label-help">Saldo berubah pada waktu posting.</span></label>
                <label>Obat<select name="medicine_id" required><option value="">Pilih obat</option>@foreach($medicines as $choice)<option value="{{ $choice->id }}" @selected($selectedMedicine == $choice->id)>{{ $choice->name }} · {{ $choice->code }} (stok layak {{ L::number($choice->available_stock ?? 0) }} {{ $choice->unit->name }})</option>@endforeach</select></label>
                <label>Satuan input<select name="unit_id" required><option value="">Pilih satuan</option>@foreach($units as $unit)<option value="{{ $unit->id }}" data-base-label="{{ $unit->name }}" data-medicine="{{ $unitsByMedicine->get($unit->id, collect())->pluck('medicine')->join(' ') }}" @selected($selectedUnit == $unit->id)>{{ $unit->name }}</option>@endforeach</select><span class="label-help" data-unit-help>Pilih obat terlebih dahulu untuk melihat faktor konversi.</span></label>
                <label>Jumlah
                    <span class="input-with-action">
                        <input name="quantity" type="number" min="1" max="1000000000" required value="{{ $selectedQty }}" placeholder="Masukkan jumlah sesuai satuan input">
                        <button type="button" class="button subtle small-btn" data-fill-remaining hidden title="Isi otomatis sesuai batas maksimum (sisa PO / saldo)">Isi maks</button>
                    </span>
                    <span class="label-help" data-qty-preview></span>
                </label>
                <label data-modes="receipt return">Distributor<select name="supplier_id"><option value="">Pilih distributor</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected($selectedSupplier == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
                <label data-modes="receipt">Baris PO (opsional)<select name="purchase_line_id"><option value="">Penerimaan tanpa PO</option>@foreach($poLines as $line)<option value="{{ $line->id }}" data-medicine="{{ $line->medicine_id }}" data-supplier="{{ $line->purchaseOrder->supplier_id }}" data-remaining="{{ $line->quantity - $line->received }}" data-po-number="{{ $line->purchaseOrder->number }}" @selected($selectedPoLine == $line->id)>{{ $line->purchaseOrder->number }} · {{ $line->medicine->name }} · sisa {{ L::number($line->quantity - $line->received) }} {{ $line->medicine->unit->name }}</option>@endforeach</select></label>
                <label data-modes="receipt opening">Nomor batch<input name="batch_number" maxlength="80" value="{{ $selectedBatchNum }}" placeholder="Contoh BTH-2026-01"></label>
                <label data-modes="receipt opening">Tanggal kedaluwarsa<input name="expires_on" type="date" value="{{ $selectedExpires }}"><span class="label-help" data-expiry-help>Untuk status Layak, tanggal harus setelah hari ini.</span></label>
                <label data-modes="receipt opening">Kelayakan<select name="eligibility"><option value="eligible" @selected($selectedEligibility === 'eligible')>Layak</option><option value="quarantine" @selected($selectedEligibility === 'quarantine')>Karantina · perlu persetujuan</option></select></label>
                <label data-modes="return disposal damage">Batch aktual<select name="batch_id"><option value="">Pilih batch</option>@foreach($batches as $batch)<option value="{{ $batch->id }}" data-medicine="{{ $batch->medicine_id }}" data-balance="{{ $batch->balance }}" @selected($selectedBatch == $batch->id)>{{ $batch->number }} · saldo {{ L::number($batch->balance) }} · ED {{ $batch->expires_on->format('d/m/Y') }}</option>@endforeach</select></label>
                <label class="full">Alasan / catatan<textarea name="reason" maxlength="500" placeholder="Wajib untuk saldo awal, retur, kerusakan, atau pemusnahan.">{{ $selectedReason }}</textarea></label>
            </div>
            <div class="buttons">
                @if(auth()->user()->can('operate') || auth()->user()->can('approve'))
                    <button class="button primary" name="post_now" value="1" data-post-now-btn><x-icon name="check" :size="16"/> Simpan &amp; langsung posting</button>
                @endif
                <button class="button" type="submit">Tinjau draft dulu <x-icon name="arrow" :size="15"/></button>
            </div>
        </form>
    </section>
</x-layout>
