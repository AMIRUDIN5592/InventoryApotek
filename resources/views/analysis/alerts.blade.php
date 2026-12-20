@php
    use App\Services\InventoryLabels as L;
    $kinds = ['' => 'Semua', 'stock' => 'Stok', 'expiry' => 'Batch', 'quality' => 'Kualitas data'];
    [$pageTitle, $pageDescription] = match (request('group')) {
        'urgent' => ['Stok menipis', 'Daftar obat dengan persediaan di bawah batas minimum.'],
        'overstock' => ['Stok berlebih', 'Daftar obat dengan persediaan di atas batas maksimum.'],
        'expiring' => ['Akan kedaluwarsa', 'Daftar batch bersaldo fisik yang mendekati atau melewati tanggal kedaluwarsa.'],
        default => ['Peringatan dini', 'Tinjau risiko stok, masa berlaku batch, dan kelengkapan data.'],
    };
@endphp
<x-layout :title="$pageTitle" section="Analisis">
    <x-page-heading :title="$pageTitle" :description="$pageDescription"/>
    <section class="panel">
        <nav class="tabs" aria-label="Jenis peringatan">@foreach($kinds as $key => $name)<a href="{{ route('alerts', array_filter(['kind'=>$key, 'state'=>request('state')])) }}" @if(request('kind','') === $key) aria-current="page" @endif>{{ $name }}</a>@endforeach</nav>
        <form class="filterbar" method="get">
            <input type="hidden" name="kind" value="{{ request('kind') }}">
            <label class="filter-relation">Kelompok<select name="group" data-dt-reload-page>
                <option value="">Semua kelompok</option>
                <option value="urgent" @selected(request('group') === 'urgent')>Stok menipis</option>
                <option value="overstock" @selected(request('group') === 'overstock')>Stok berlebih</option>
                <option value="expiring" @selected(request('group') === 'expiring')>Akan kedaluwarsa</option>
            </select></label>
            <label>Kondisi<select name="state"><option value="active">Masih aktif</option><option value="resolved" @selected(request('state') === 'resolved')>Sudah selesai</option></select></label>
            <button class="button"><x-icon name="search" :size="15"/> Terapkan</button>
        </form>
        <div class="table-wrap"><table data-dt-server="{{ route('alerts') }}" data-dt-total="{{ $totalCount }}" data-dt-filtered="{{ $alerts->total() }}" data-dt-length="15"><thead><tr><th>Obat / batch</th><th>Kondisi</th><th>Tingkat</th><th data-cell-class="nowrap">Terakhir diperbarui</th><th>Tindak lanjut</th></tr></thead><tbody>
            @foreach($alerts as $alert)<tr><td><strong>{{ $alert->medicine->name }}</strong><small>
                @if($alert->batch)<a href="{{ route('batch.show', $alert->batch) }}">{{ $alert->batch->number }}</a>@else<a href="{{ route('analysis.index', ['mode' => 'min-max', 'q' => $alert->medicine->code]) }}">{{ $alert->medicine->code }}</a>@endif
                </small></td><td>{{ $alert->message }}</td><td><x-badge :value="$alert->severity" :label="$alert->kind === 'expiry' ? (L::DTE[$alert->severity] ?? L::label($alert->severity)) : L::label($alert->severity)"/></td><td class="nowrap">{{ $alert->updated_at->format('d/m/Y H:i') }}</td>
                <td>@if($alert->resolved_at)<x-badge value="completed" label="Selesai"/>@elseif($alert->acknowledged_at)<x-badge value="approved" label="Dibaca · tetap aktif"/>@else @can('draft')<form method="post" action="{{ route('alerts.ack', $alert) }}">@csrf <button class="button">Tandai dibaca</button></form>@else Aktif @endcan @endif</td>
            </tr>@endforeach
        </tbody></table></div><div class="dt-laravel-pagination">{{ $alerts->links() }}</div>
    </section>
</x-layout>
