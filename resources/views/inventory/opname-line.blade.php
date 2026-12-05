<div class="line-row" data-line>
    <label class="field">Batch<select name="lines[{{ $index }}][batch_id]" required><option value="">Pilih batch</option>@foreach($batches as $batch)<option value="{{ $batch->id }}" @selected(($line['batch_id'] ?? null) == $batch->id)>{{ $batch->number }} · {{ $batch->medicine->name }} ({{ $batch->medicine->unit->name }})</option>@endforeach</select></label>
    <label class="field">Jumlah fisik<input name="lines[{{ $index }}][physical]" value="{{ $line['physical'] ?? '' }}" type="number" min="0" max="2000000000" required></label>
    <button class="icon-button" type="button" data-remove-line aria-label="Hapus baris"><x-icon name="close" :size="16"/></button>
</div>
