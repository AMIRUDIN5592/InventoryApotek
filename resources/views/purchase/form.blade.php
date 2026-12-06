<x-layout title="Buat pesanan" section="Purchase order">
    <x-page-heading title="Buat pesanan" description="Siapkan draft untuk ditinjau sebelum pesanan dikirim ke distributor."><a class="button" href="{{ route('purchase.index') }}">Kembali</a></x-page-heading>
    @if($result)<div class="notice"><x-icon name="spark" :size="17"/>Snapshot #{{ $result->analysis_run_id }} · {{ $result->medicine->name }} · Q metode {{ $result->recommended ?? '—' }} {{ $result->medicine->unit->name }}</div>@endif
    <section class="panel panel-form"><div class="panel-heading"><h2>Rincian pesanan</h2></div>
        <form class="panel-body" method="post" action="{{ route('purchase.store') }}" data-purchase-form @if(!$result) data-line-editor @endif data-busy>@csrf
            @if($result)<input type="hidden" name="result_id" value="{{ $result->id }}">@endif
            <div class="form-grid">
                <label>Distributor<select name="supplier_id" required><option value="">Pilih distributor</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id', $result?->medicine->supplier_id) == $supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
                <label>Perkiraan tiba (ETA)<input name="eta" type="date" min="{{ today()->toDateString() }}" value="{{ old('eta') }}"></label>
                <label class="full">Alasan pemesanan<textarea name="reason" maxlength="500" required placeholder="Catat kebutuhan dan alasan perubahan jumlah dari usulan.">{{ old('reason') }}</textarea></label>
            </div>
            @if($result)
                <div class="form-grid spaced">
                    <input type="hidden" name="lines[0][medicine_id]" value="{{ $result->medicine_id }}">
                    <label class="full">Jumlah dipesan ({{ $result->medicine->unit->name }})<input name="lines[0][quantity]" type="number" min="1" max="1000000000" value="{{ old('lines.0.quantity', $result->recommended) }}" required>
                    @if($result->recommended > 0 && $result->medicine->conversions->isNotEmpty())<span class="label-help">Pembulatan kemasan: {{ $result->medicine->conversions->map(fn ($unit) => $unit->name.' → '.(int) (ceil($result->recommended / $unit->pivot->factor) * $unit->pivot->factor).' '.$result->medicine->unit->name)->join(' · ') }}</span>@endif
                    </label>
                </div>
            @else
                <div class="line-items spaced">@foreach(array_values(old('lines', [[]])) as $index => $line)@include('purchase.line', ['index' => $index, 'line' => $line])@endforeach</div>
                <template>@include('purchase.line', ['index' => '__INDEX__', 'line' => []])</template>
            @endif
            <div class="buttons">@if(!$result)<button class="button" type="button" data-add-line><x-icon name="plus" :size="15"/> Tambah obat</button>@endif<button class="button primary">Simpan draft</button></div>
        </form>
    </section>
</x-layout>
