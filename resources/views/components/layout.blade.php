@props(['title', 'section' => 'Ruang kerja'])
@php
    use App\Services\InventoryLabels as L;
    $nav = [
        'Ringkasan' => [['Dashboard', 'dashboard', 'grid', []]],
        'Operasional' => [
            ['Master data', 'master.index', 'pill', []], ['Mutasi stok', 'inventory.index', 'arrows', []],
            ['Batch & kedaluwarsa', 'batches', 'box', []], ['Purchase order', 'purchase.index', 'cart', []],
            ['Stock opname', 'opname.index', 'clipboard', []],
        ],
        'Analisis' => [
            ['Min-Max Stock', 'analysis.index', 'chart', ['mode' => 'min-max']], ['FSN Analysis', 'analysis.index', 'layers', ['mode' => 'fsn']],
            ['Rekomendasi', 'analysis.index', 'spark', ['mode' => 'rekomendasi']], ['Peringatan dini', 'alerts', 'bell', []],
            ['Laporan', 'reports', 'file', []],
        ],
        'Pengaturan' => array_filter([
            ['Parameter metode', 'settings', 'settings', []],
            auth()->user()->can('master') ? ['Pengguna', 'users', 'users', []] : null,
            auth()->user()->can('audit') ? ['Audit aktivitas', 'audit', 'shield', []] : null,
        ]),
    ];
    $current = request()->route()?->getName();
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $title }} · Tobat Farma Dua</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/dataTables.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/inventory.css') }}">
    <script src="{{ asset('assets/vendor/jquery.min.js') }}" defer></script>
    <script src="{{ asset('assets/vendor/select2.min.js') }}" defer></script>
    <script src="{{ asset('assets/vendor/dataTables.min.js') }}" defer></script>
    <script src="{{ asset('assets/inventory.js') }}" defer></script>
</head>
<body>
<a class="skip" href="#main">Lewati ke konten</a>
<div class="app-shell">
    <aside id="navigation" class="sidebar">
        <a href="{{ route('dashboard') }}" class="brand">
            <span class="brand-mark" aria-hidden="true"><i></i><i></i></span>
            <span><strong>Tobat Farma Dua</strong><small>Sistem persediaan apotek</small></span>
        </a>
        <nav aria-label="Navigasi utama">
            @foreach($nav as $group => $links)
                <div class="nav-group">
                    <p>{{ $group }}</p>
                    @foreach($links as [$name, $routeName, $icon, $routeParams])
                        @php
                            $active = ($current === $routeName && (!isset($routeParams['mode']) || request()->route('mode') === $routeParams['mode']))
                                || ($routeName === 'master.index' && str_starts_with($current, 'master.'))
                                || ($routeName === 'inventory.index' && str_starts_with($current, 'inventory.'))
                                || ($routeName === 'batches' && $current === 'batch.show')
                                || ($routeName === 'purchase.index' && str_starts_with($current, 'purchase.'))
                                || ($routeName === 'opname.index' && str_starts_with($current, 'opname.'))
                                || ($routeName === 'analysis.index' && ($routeParams['mode'] ?? '') === 'fsn' && $current === 'analysis.sensitivity');
                        @endphp
                        <a href="{{ route($routeName, $routeParams) }}" @class(['nav-link', 'is-active' => $active]) @if($active) aria-current="page" @endif>
                            <x-icon :name="$icon" :size="17"/><span>{{ $name }}</span>
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>
        <div class="sidebar-bottom">
            <div class="account">
                <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 2)) }}</span>
                <span><strong>{{ auth()->user()->name }}</strong><small>{{ collect(auth()->user()->roles)->map(fn ($role) => L::label($role))->join(' · ') }}</small></span>
                <form action="{{ route('logout') }}" method="post">@csrf <button aria-label="Keluar" title="Keluar" class="icon-button"><x-icon name="logout" :size="18"/></button></form>
            </div>
        </div>
    </aside>
    <button type="button" class="scrim" aria-label="Tutup navigasi" data-menu-close hidden></button>
    <div class="workspace">
        <header class="topbar">
            <div class="breadcrumbs">
                <button class="mobile-toggle icon-button" type="button" data-menu-open aria-controls="navigation" aria-expanded="false" aria-label="Buka navigasi"><x-icon name="menu"/></button>
                <span>{{ $section }}</span><x-icon name="chevron" :size="13"/><strong>{{ $title }}</strong>
            </div>
            <div class="top-actions">
                @if(config('inventory.simulation'))<span class="simulation"><span></span> Data simulasi</span>@endif
                <div class="notif-menu" data-notif-menu>
                    <button type="button" class="icon-button alert-link" data-notif-toggle aria-expanded="false" aria-haspopup="true" aria-controls="notif-popover" aria-label="Peringatan dini ({{ $bellSummary['total'] }})">
                        <x-icon name="bell" :size="19"/>
                        <span @class(['notif-badge', 'is-zero' => $bellSummary['total'] === 0])>{{ $bellSummary['total'] > 99 ? '99+' : $bellSummary['total'] }}</span>
                    </button>
                    <div id="notif-popover" class="notif-popover" data-notif-popover role="region" aria-label="Ringkasan peringatan" hidden>
                        <div class="notif-head">
                            <strong>Ringkasan peringatan</strong>
                            <span>{{ L::number($bellSummary['total']) }} total</span>
                        </div>
                        <div class="notif-list">
                            <a class="notif-item" href="{{ route('alerts', ['kind' => 'stock', 'group' => 'urgent']) }}">
                                <span class="metric-icon rose"><x-icon name="alert" :size="16"/></span>
                                <span class="notif-copy"><strong>Stok perlu tindakan</strong><small>Kosong, kritis, dan rendah</small></span>
                                <span class="badge badge-critical">{{ L::number($bellSummary['urgent']) }}</span>
                            </a>
                            <a class="notif-item" href="{{ route('analysis.index', ['mode' => 'min-max', 'status' => 'overstock']) }}">
                                <span class="metric-icon indigo"><x-icon name="layers" :size="16"/></span>
                                <span class="notif-copy"><strong>Stok berlebih</strong><small>Di atas batas maksimum</small></span>
                                <span class="badge badge-overstock">{{ L::number($bellSummary['overstock']) }}</span>
                            </a>
                            <a class="notif-item" href="{{ route('alerts', ['kind' => 'expiry', 'group' => 'expiring']) }}">
                                <span class="metric-icon amber"><x-icon name="clock" :size="16"/></span>
                                <span class="notif-copy"><strong>Akan kedaluwarsa</strong><small>Batch dengan saldo fisik</small></span>
                                <span class="badge badge-high">{{ L::number($bellSummary['expiry']) }}</span>
                            </a>
                        </div>
                        <a class="notif-foot" href="{{ route('alerts') }}">Lihat semua peringatan <x-icon name="arrow" :size="14"/></a>
                    </div>
                </div>
            </div>
        </header>
        <main id="main" class="content" tabindex="-1">
            @if(session('warning'))<div class="notice warn" role="status"><x-icon name="alert" :size="18"/>{{ session('warning') }}</div>@endif
            @if(session('success'))<div class="notice good" role="status"><x-icon name="check" :size="18"/>{{ session('success') }}</div>@endif
            @if($errors->any())
                <div class="notice error" role="alert"><x-icon name="alert" :size="18"/><div><strong>Periksa kembali isian.</strong><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div></div>
            @endif
            {{ $slot }}
        </main>
        <footer class="footer"><span>Apotek Tobat Farma Dua</span><span>Waktu setempat · Asia/Jakarta</span></footer>
    </div>
</div>
</body>
</html>
