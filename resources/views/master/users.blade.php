@php use App\Services\InventoryLabels as L; @endphp
<x-layout title="Pengguna" section="Pengaturan">
    <x-page-heading title="Pengguna" description="Kelola akun, status akses, dan penugasan peran.">
        @if($entry->exists)<a class="button" href="{{ route('users') }}"><x-icon name="plus" :size="17"/> Akun baru</a>@endif
    </x-page-heading>
    <div class="split">
        <section class="panel">
            <div class="panel-heading"><h2>Daftar akun</h2></div>
            <div class="table-wrap"><table data-dt-server="{{ route('users') }}" data-dt-total="{{ $totalCount }}" data-dt-filtered="{{ $users->total() }}" data-dt-length="15"><thead><tr><th>Pengguna</th><th data-orderable="false">Peran</th><th>Status</th><th data-orderable="false">Aksi</th></tr></thead><tbody>
            @foreach($users as $user)<tr><td><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></td><td>{{ collect($user->roles)->map(fn ($r) => L::label($r))->join(', ') }}</td><td><x-badge :value="$user->active ? 'eligible' : 'muted'" :label="$user->active ? 'Aktif' : 'Nonaktif'"/></td><td><a class="text-link" href="{{ route('users', ['edit' => $user->id]) }}">Ubah</a></td></tr>@endforeach
            </tbody></table></div><div class="dt-laravel-pagination">{{ $users->links() }}</div>
        </section>
        <section class="panel panel-form">
            <div class="panel-heading"><h2>{{ $entry->exists ? 'Ubah akun' : 'Tambah akun' }}</h2></div>
            <form class="panel-body" method="post" action="{{ route('users.store') }}" data-user-form data-busy>@csrf
                <input type="hidden" name="id" value="{{ $entry->id }}">
                <div class="form-grid">
                    <label class="full">Nama<input name="name" value="{{ old('name', $entry->name) }}" required></label>
                    <label>Username<input name="username" value="{{ old('username', $entry->username) }}" required></label>
                    <label>Email<input name="email" type="email" value="{{ old('email', $entry->email) }}" required></label>
                    <label>Kata sandi<span class="password-field"><input id="user-password" name="password" type="password" autocomplete="new-password" minlength="12" @required(!$entry->exists)><button class="icon-button" type="button" data-password="user-password" aria-label="Lihat kata sandi"><x-icon name="eye" :size="16"/></button></span><small class="label-help" data-password-len>{{ $entry->exists ? 'Kosongkan jika tidak mengganti.' : 'Minimal 12 karakter.' }}</small></label>
                    <label>Konfirmasi kata sandi<span class="password-field"><input id="user-password-confirm" name="password_confirmation" type="password" autocomplete="new-password" @required(!$entry->exists)><button class="icon-button" type="button" data-password="user-password-confirm" aria-label="Lihat kata sandi"><x-icon name="eye" :size="16"/></button></span><small class="label-help" data-password-match></small></label>
                    <div class="full field">Peran<div class="checklist">@foreach(L::ROLES as $key => $role)<label><input name="roles[]" type="checkbox" value="{{ $key }}" @checked(in_array($key, old('roles', $entry->roles ?? []), true))>{{ $role }}</label>@endforeach</div></div>
                    <label>Status<select name="active"><option value="1" @selected(old('active', $entry->active ?? true))>Aktif</option><option value="0" @selected(!old('active', $entry->active ?? true))>Nonaktif</option></select></label>
                </div>
                <div class="buttons"><button class="button primary">Simpan akun</button></div>
            </form>
        </section>
    </div>
</x-layout>
