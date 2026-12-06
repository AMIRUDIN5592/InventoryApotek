<x-layout title="Sesi opname baru" section="Stock opname">
    <x-page-heading title="Sesi opname baru" description="Masukkan hasil hitung fisik pada satuan dasar setiap batch."><a class="button" href="{{ route('opname.index') }}">Kembali</a></x-page-heading>
    <section class="panel panel-form"><div class="panel-heading"><h2>Hitung fisik</h2></div>
        <form class="panel-body" method="post" action="{{ route('opname.store') }}" data-opname-form data-line-editor data-busy>@csrf
            <label class="field">Catatan sesi<textarea name="reason" maxlength="500" required>{{ old('reason') }}</textarea></label>
            <div class="line-items spaced">
                @foreach(array_values(old('lines', [[]])) as $index => $line)
                    @include('inventory.opname-line', ['index' => $index, 'line' => $line])
                @endforeach
            </div>
            <template>@include('inventory.opname-line', ['index' => '__INDEX__', 'line' => []])</template>
            <div class="buttons"><button class="button" type="button" data-add-line><x-icon name="plus" :size="15"/> Tambah batch</button><button class="button primary">Ajukan persetujuan</button></div>
        </form>
    </section>
</x-layout>
