@php use App\Services\InventoryLabels as L; @endphp
<div class="line-row" data-line>
    <label class="field">Batch<select name="lines[{{ $index }}][batch_id]" required><option value="">Pilih batch</option>@foreach($batches as $batch)<option value="{{ $batch->id }}" data-balance="{{ $batch->balance }}" data-unit="{{ $batch->medicine->unit->name }}" @selected(($line['batch_id'] ?? null) == $batch->id)>{{ $batch->number }} · {{ $batch->medicine->name }} · saldo sistem {{ L::number($batch->balance) }} {{ $batch->medicine->unit->name }}</option>@endforeach</select></label>
    <label class="field">Jumlah fisik<input name="lines[{{ $index }}][physical]" value="{{ $line['physical'] ?? '' }}" type="number" min="0" max="2000000000" required placeholder="Hasil hitung fisik"><span class="label-help" data-opname-diff></span></label>
    <button class="icon-button" type="button" data-remove-line aria-label="Hapus baris"><x-icon name="close" :size="16"/></button>
</div>
