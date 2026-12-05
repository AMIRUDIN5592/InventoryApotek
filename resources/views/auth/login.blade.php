<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · Tobat Farma Dua</title>
    <link rel="stylesheet" href="{{ asset('assets/inventory.css') }}">
    <script src="{{ asset('assets/inventory.js') }}" defer></script>
</head>
<body class="login-body">
<main class="login-shell">
    <section class="login-identity" aria-label="Identitas aplikasi">
        <div class="brand"><span class="brand-mark" aria-hidden="true"><i></i><i></i></span><span><strong>Tobat Farma Dua</strong><small>Sistem persediaan apotek</small></span></div>
        <div class="login-copy"><h2>Persediaan<br> Apotek</h2><p>Stok, batch, dan pengadaan dalam satu ruang kerja.</p></div>
        <div class="login-pattern" aria-hidden="true"><div></div><div></div><div></div><div></div></div>
    </section>
    <section class="login-form">
        @if(config('inventory.simulation'))<div class="simulation"><span></span> Data simulasi</div>@endif
        <h1>Masuk ke ruang kerja</h1><p>Gunakan akun yang diberikan oleh administrator.</p>
        @if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('login.submit') }}">
            @csrf
            <label>Username atau email<input name="identity" autocomplete="username" required value="{{ old('identity') }}" placeholder="Username atau email"></label>
            <div class="field"><label for="password">Kata sandi</label><span class="password-field"><input id="password" name="password" type="password" autocomplete="current-password" required><button class="icon-button" type="button" data-password="password" aria-label="Lihat kata sandi"><x-icon name="eye" :size="18"/></button></span></div>
            <button class="button primary" type="submit">Masuk <x-icon name="arrow" :size="18"/></button>
        </form>
    </section>
</main>
</body>
</html>
