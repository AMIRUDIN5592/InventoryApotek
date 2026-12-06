<x-layout title="Audit aktivitas" section="Pengaturan">
    <x-page-heading title="Audit aktivitas" description="Telusuri aktor, waktu, referensi, dan rincian perubahan."/>
    <section class="panel"><form class="filterbar" method="get"><label class="search-field">Aksi<input type="search" name="q" value="{{ request('q') }}" placeholder="Cari jenis aktivitas"></label><label class="filter-relation">Aktor<select name="user_id"><option value="">Semua aktor</option>@foreach($users as $user)<option value="{{ $user->id }}" @selected(request('user_id') == $user->id)>{{ $user->name }}{{ $user->username ? ' · '.$user->username : '' }}</option>@endforeach</select></label><button class="button"><x-icon name="search" :size="15"/> Terapkan</button></form>
        @if($entries->isEmpty())<x-empty title="Aktivitas tidak ditemukan" icon="shield"/>
        @else<div class="table-wrap"><table><thead><tr><th>Waktu</th><th>Aktor</th><th>Aksi</th><th>Referensi</th><th>Perubahan</th></tr></thead><tbody>
            @foreach($entries as $entry)<tr><td class="nowrap">{{ $entry->created_at->format('d/m/Y H:i') }}</td><td>{{ $entry->user?->name ?? 'Sistem' }}</td><td>{{ $entry->action }}</td><td>{{ $entry->subject }}</td><td>@if($entry->changes)<details><summary>Rincian</summary><pre class="audit-json">{{ json_encode($entry->changes, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details>@else — @endif</td></tr>@endforeach
        </tbody></table></div>{{ $entries->links() }}@endif
    </section>
</x-layout>
