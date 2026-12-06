@php
    $type = ['medicines' => 'obat', 'categories' => 'kategori', 'units' => 'satuan', 'suppliers' => 'distributor'][$section];
    $title = ($entry->exists ? 'Ubah ' : 'Tambah ').$type;
    $existingConversions = $section === 'medicines' && $entry->exists ? $entry->conversions->pluck('pivot.factor', 'id') : collect();
@endphp
<x-layout :title="$title" section="Master data">
    <x-page-heading :title="$title" description="Gunakan kode unik yang konsisten dengan identitas obat, satuan, atau distributor.">
        <a class="button" href="{{ route('master.index', ['section' => $section]) }}">Kembali</a>
    </x-page-heading>
    <div class="stack">
        <section class="panel panel-form">
            <div class="panel-heading"><h2>Informasi dasar</h2></div>
            <form class="panel-body" method="post" action="{{ route('master.store', [$section, $entry->id]) }}" data-master-form data-busy>
                @csrf
                <div class="form-grid">
                    <label>Kode<input name="code" maxlength="40" value="{{ old('code', $entry->code) }}" data-uppercase required placeholder="Contoh OBT-025"></label>
                    <label>Nama<input name="name" maxlength="120" value="{{ old('name', $entry->name) }}" required></label>
                    @if($section === 'medicines')
                        <label>Kekuatan<input name="strength" maxlength="60" value="{{ old('strength', $entry->strength) }}" placeholder="Contoh 500 mg"></label>
                        <label>Bentuk<input name="form" maxlength="60" value="{{ old('form', $entry->form) }}" placeholder="Contoh Tablet" required></label>
                        <label>Kategori<select name="category_id" required><option value="">Pilih kategori</option>@foreach($categories as $option)<option value="{{ $option->id }}" @selected(old('category_id', $entry->category_id) == $option->id)>{{ $option->name }}{{ $option->active ? '' : ' (nonaktif)' }}</option>@endforeach</select></label>
                        <label>Satuan dasar<select name="unit_id" required><option value="">Pilih satuan dasar</option>@foreach($units as $option)<option value="{{ $option->id }}" @selected(old('unit_id', $entry->unit_id) == $option->id)>{{ $option->name }}{{ $option->active ? '' : ' (nonaktif)' }}</option>@endforeach</select></label>
                        <label>Distributor utama<select name="supplier_id"><option value="">Belum ditetapkan</option>@foreach($suppliers as $option)<option value="{{ $option->id }}" @selected(old('supplier_id', $entry->supplier_id) == $option->id)>{{ $option->name }}{{ $option->active ? '' : ' (nonaktif)' }}</option>@endforeach</select><small class="label-help">Riwayat penerimaan distributor ini digunakan untuk menghitung lead time.</small></label>
                        <label>Distributor terkait<select name="suppliers[]" multiple data-placeholder="Pilih distributor terkait">@foreach($suppliers as $option)<option value="{{ $option->id }}" @selected(in_array($option->id, old('suppliers', $entry->exists ? $entry->suppliers->modelKeys() : [])))>{{ $option->name }}</option>@endforeach</select></label>
                        <details class="disclosure full" @if($existingConversions->isNotEmpty() || old('conversions')) open @endif>
                            <summary>Konversi satuan</summary>
                            <p class="surface-text">Masukkan jumlah satuan dasar dalam satu kemasan. Kosongkan satuan yang tidak dipakai.</p>
                            <div class="form-grid spaced">@foreach($units as $option)<label data-conversion-row="{{ $option->id }}">{{ $option->name }}<input type="number" min="1" max="1000000" name="conversions[{{ $option->id }}]" data-conversion-unit="{{ $option->id }}" value="{{ old('conversions.'.$option->id, $existingConversions->get($option->id)) }}" placeholder="Contoh 100"><span class="label-help" data-conversion-help="{{ $option->id }}"></span></label>@endforeach</div>
                        </details>
                    @elseif($section === 'suppliers')
                        <label>Kontak bisnis<input name="contact" maxlength="180" value="{{ old('contact', $entry->contact) }}"></label>
                    @endif
                    <label>Status<select name="active"><option value="1" @selected(old('active', $entry->active ?? true))>Aktif</option><option value="0" @selected(!old('active', $entry->active ?? true))>Nonaktif</option></select></label>
                </div>
                <div class="buttons"><button class="button primary">Simpan data</button></div>
            </form>
        </section>
    </div>
</x-layout>
