@php
    use App\Services\InventoryLabels as L;
    $types = auth()->user()->can('operate') ? ['receipt','issue','return','damage','disposal'] : ['return','damage','disposal'];
    if(auth()->user()->can('approve')) $types[] = 'opening';
    $unitsByMedicine = $medicines->flatMap(fn ($m) => collect([$m->unit_id])->merge($m->conversions->pluck('id'))->map(fn ($unit) => ['unit' => $unit, 'medicine' => $m->id]))->groupBy('unit');
@endphp
<x-layout title="Catat mutasi" section="Mutasi stok">
    <x-page-heading title="Catat mutasi" description="Buat draft dan periksa rincian sebelum memposting perubahan persediaan.">
        <a class="button" href="{{ route('inventory.index') }}">Kembali</a>
    </x-page-heading>
    <section class="panel panel-form">
        <div class="panel-heading"><h2>Rincian transaksi</h2></div>
        <form class="panel-body" method="post" action="{{ route('inventory.draft') }}" data-movement data-busy>
            @csrf
            <input name="token" type="hidden" value="{{ old('token', $token) }}">
            <div class="form-grid">
                <label>Jenis mutasi<select name="type" required>@foreach($types as $type)<option value="{{ $type }}" @selected(old('type', request('type', $types[0])) === $type)>{{ L::label($type) }}</option>@endforeach</select></label>
                <label>Referensi dokumen<input name="reference" maxlength="100" required value="{{ old('reference') }}" placeholder="Nomor faktur atau dokumen internal"></label>
                <label>Tanggal dokumen<input type="date" name="document_on" max="{{ today()->toDateString() }}" value="{{ old('document_on', today()->toDateString()) }}"><span class="label-help">Saldo berubah pada waktu posting.</span></label>
                <label>Obat<select name="medicine_id" required><option value="">Pilih obat</option>@foreach($medicines as $choice)<option value="{{ $choice->id }}" @selected(old('medicine_id', request('medicine')) == $choice->id)>{{ $choice->name }} · {{ $choice->code }}</option>@endforeach</select></label>
                <label>Jumlah<input name="quantity" type="number" min="1" max="1000000000" required value="{{ old('quantity') }}"></label>
                <label>Satuan input<select name="unit_id" required><option value="">Pilih satuan</option>@foreach($units as $unit)<option value="{{ $unit->id }}" data-medicine="{{ $unitsByMedicine->get($unit->id, collect())->pluck('medicine')->join(' ') }}" @selected(old('unit_id', request('unit')) == $unit->id)>{{ $unit->name }}</option>@endforeach</select></label>
                <label data-modes="receipt return">Distributor<select name="supplier_id"><option value="">Pilih distributor</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id', request('supplier')) == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
                <label data-modes="receipt">Baris PO (opsional)<select name="purchase_line_id"><option value="">Penerimaan tanpa PO</option>@foreach($poLines as $line)<option value="{{ $line->id }}" data-medicine="{{ $line->medicine_id }}" data-supplier="{{ $line->purchaseOrder->supplier_id }}" @selected(old('purchase_line_id', request('line')) == $line->id)>{{ $line->purchaseOrder->number }} · sisa {{ $line->quantity - $line->received }}</option>@endforeach</select></label>
                <label data-modes="receipt opening">Nomor batch<input name="batch_number" maxlength="80" value="{{ old('batch_number') }}"></label>
                <label data-modes="receipt opening">Tanggal kedaluwarsa<input name="expires_on" type="date" value="{{ old('expires_on') }}"></label>
                <label data-modes="receipt opening">Kelayakan<select name="eligibility"><option value="eligible">Layak</option><option value="quarantine" @selected(old('eligibility') === 'quarantine')>Karantina · perlu persetujuan</option></select></label>
                <label data-modes="return disposal damage">Batch aktual<select name="batch_id"><option value="">Pilih batch</option>@foreach($batches as $batch)<option value="{{ $batch->id }}" data-medicine="{{ $batch->medicine_id }}" @selected(old('batch_id') == $batch->id)>{{ $batch->number }} · saldo {{ $batch->balance }}</option>@endforeach</select></label>
                <label class="full">Alasan / catatan<textarea name="reason" maxlength="500" placeholder="Wajib untuk saldo awal, retur, kerusakan, atau pemusnahan.">{{ old('reason') }}</textarea></label>
            </div>
            <div class="buttons"><button class="button primary">Tinjau draft <x-icon name="arrow" :size="16"/></button></div>
        </form>
    </section>
</x-layout>
