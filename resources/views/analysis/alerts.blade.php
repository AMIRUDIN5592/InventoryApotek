@php use App\Services\InventoryLabels as L; $kinds = ['' => 'Semua', 'stock' => 'Stok', 'expiry' => 'Batch', 'quality' => 'Kualitas data']; @endphp
<x-layout title="Peringatan dini" section="Analisis">
    <x-page-heading title="Peringatan dini" description="Tinjau risiko stok, masa berlaku batch, dan kelengkapan data."/>
    <section class="panel">
        <nav class="tabs" aria-label="Jenis peringatan">@foreach($kinds as $key => $name)<a href="{{ route('alerts', array_filter(['kind'=>$key, 'state'=>request('state')])) }}" @if(request('kind','') === $key) aria-current="page" @endif>{{ $name }}</a>@endforeach</nav>
        <form class="filterbar"><input type="hidden" name="kind" value="{{ request('kind') }}"><label>Kondisi<select name="state"><option value="active">Masih aktif</option><option value="resolved" @selected(request('state') === 'resolved')>Sudah selesai</option></select></label><button class="button">Terapkan</button></form>
        @if($alerts->isEmpty())<x-empty title="Tidak ada peringatan pada filter ini" icon="bell"/>
        @else <div class="table-wrap"><table><thead><tr><th>Obat / batch</th><th>Kondisi</th><th>Tingkat</th><th>Terakhir diperbarui</th><th>Tindak lanjut</th></tr></thead><tbody>
            @foreach($alerts as $alert)<tr><td><strong>{{ $alert->medicine->name }}</strong><small>
                @if($alert->batch)<a href="{{ route('batch.show', $alert->batch) }}">{{ $alert->batch->number }}</a>@else<a href="{{ route('analysis.index', ['mode' => 'min-max', 'q' => $alert->medicine->code]) }}">{{ $alert->medicine->code }}</a>@endif
                </small></td><td>{{ $alert->message }}</td><td><x-badge :value="$alert->severity" :label="$alert->kind === 'expiry' ? (L::DTE[$alert->severity] ?? L::label($alert->severity)) : L::label($alert->severity)"/></td><td class="nowrap">{{ $alert->updated_at->format('d/m/Y H:i') }}</td>
                <td>@if($alert->resolved_at)<x-badge value="completed" label="Selesai"/>@elseif($alert->acknowledged_at)<x-badge value="approved" label="Dibaca · tetap aktif"/>@else @can('draft')<form method="post" action="{{ route('alerts.ack', $alert) }}">@csrf <button class="button">Tandai dibaca</button></form>@else Aktif @endcan @endif</td>
            </tr>@endforeach
        </tbody></table></div>{{ $alerts->links() }}@endif
    </section>
</x-layout>
