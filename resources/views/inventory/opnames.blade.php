<x-layout title="Stock opname" section="Operasional">
    <x-page-heading title="Stock opname" description="Bandingkan hitungan fisik dengan saldo sistem dan tinjau selisih per batch.">
        @can('operate')<a class="button primary" href="{{ route('opname.form') }}"><x-icon name="plus" :size="17"/> Sesi baru</a>@endcan
    </x-page-heading>
    <section class="panel">
        <div class="table-wrap"><table data-dt-server="{{ route('opname.index') }}" data-dt-total="{{ $totalCount }}" data-dt-filtered="{{ $entries->total() }}" data-dt-length="15"><thead><tr><th>Sesi</th><th>Cutoff</th><th>Petugas</th><th>Alasan</th><th class="numeric">Batch</th><th>Status</th></tr></thead><tbody>
            @foreach($entries as $entry)<tr><td><a href="{{ route('opname.show', $entry) }}"><strong>{{ $entry->number }}</strong></a></td><td>{{ $entry->cutoff->format('d/m/Y H:i') }}</td><td>{{ $entry->user->name }}</td><td>{{ $entry->reason }}</td><td class="numeric">{{ $entry->lines_count }}</td><td><x-badge :value="$entry->status"/></td></tr>@endforeach
        </tbody></table></div><div class="dt-laravel-pagination">{{ $entries->links() }}</div>
    </section>
</x-layout>
