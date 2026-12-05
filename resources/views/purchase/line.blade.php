<div class="line-row" data-line>
    <label class="field">Obat<select name="lines[{{ $index }}][medicine_id]" required><option value="">Pilih obat</option>@foreach($medicines as $m)<option value="{{ $m->id }}" @selected(($line['medicine_id'] ?? null) == $m->id)>{{ $m->name }} · {{ $m->code }} ({{ $m->unit->name }})</option>@endforeach</select></label>
    <label class="field">Jumlah satuan dasar<input type="number" name="lines[{{ $index }}][quantity]" min="1" max="1000000000" value="{{ $line['quantity'] ?? '' }}" required></label>
    <button class="icon-button" type="button" data-remove-line aria-label="Hapus baris"><x-icon name="close" :size="16"/></button>
</div>
