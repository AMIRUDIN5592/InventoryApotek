<x-layout title="Detail stock opname" section="Stock opname">
    <x-page-heading :title="$opname->number" :description="'Cutoff '.$opname->cutoff->format('d/m/Y H:i').' WIB · '.$opname->user->name"><x-badge :value="$opname->status"/><a class="button" href="{{ route('opname.index') }}">Kembali</a></x-page-heading>
    <div class="split"><section class="panel">
        <div class="panel-heading"><div><h2>Rekonsiliasi batch</h2><p>{{ $opname->reason }}</p></div></div>
        <div class="table-wrap"><table data-dt-client="full" data-dt-length="15"><thead><tr><th>Obat / batch</th><th class="numeric">Sistem</th><th class="numeric">Fisik</th><th class="numeric">Selisih</th></tr></thead><tbody>
            @foreach($opname->lines as $line)<tr><td>{{ $line->batch->medicine->name }}<small><a href="{{ route('batch.show', $line->batch) }}">{{ $line->batch->number }}</a> · {{ $line->batch->medicine->unit->name }}</small></td><td class="numeric">{{ $line->system_balance }}</td><td class="numeric">{{ $line->physical_balance }}</td><td class="numeric">{{ $line->physical_balance - $line->system_balance }}</td></tr>@endforeach
        </tbody></table></div>
        @if($opname->decision)<div class="panel-body surface-text">{{ $opname->decision }} @if($opname->movement)<a class="text-link" href="{{ route('inventory.show', $opname->movement) }}">Lihat penyesuaian</a>@endif</div>@endif
    </section>
    @can('approve')
        @if($opname->status === 'pending')
            <section class="panel panel-form"><div class="panel-heading"><div><h2>Tinjau hitungan</h2><p>Saldo diposting jika batch tetap konsisten dengan cutoff sesi.</p></div></div>
                <form method="post" class="panel-body" action="{{ route('opname.decide', $opname) }}">@csrf
                    <label class="field">Alasan keputusan<textarea name="reason" required maxlength="500">{{ old('reason') }}</textarea></label>
                    <div class="buttons"><button class="button primary" name="action" value="approve">Setujui dan posting</button><button class="button danger" name="action" value="reject">Tolak</button></div>
                </form>
            </section>
        @endif
    @endcan
    </div>
</x-layout>
