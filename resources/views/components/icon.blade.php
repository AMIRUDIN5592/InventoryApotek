@props(['name', 'size' => 20])
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('grid')<rect x="3.5" y="3.5" width="6.5" height="6.5" rx="1"/><rect x="14" y="3.5" width="6.5" height="6.5" rx="1"/><rect x="3.5" y="14" width="6.5" height="6.5" rx="1"/><rect x="14" y="14" width="6.5" height="6.5" rx="1"/>@break
        @case('pill')<path d="m8.2 4.9-3.3 3.3a6 6 0 0 0 0 8.5l2.4 2.4a6 6 0 0 0 8.5 0l3.3-3.3a6 6 0 0 0 0-8.5l-2.4-2.4a6 6 0 0 0-8.5 0Z"/><path d="m7 17 10-10"/>@break
        @case('arrows')<path d="M8 20V4m-4 4 4-4 4 4m4-4v16m-4-4 4 4 4-4"/>@break
        @case('box')<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3ZM4 7.5l8 4.5 8-4.5M12 12v9m-4-15.8 8 4.5"/>@break
        @case('cart')<path d="M3 4h2l2.4 11h10.9l2-8H6"/><circle cx="9" cy="19" r="1"/><circle cx="18" cy="19" r="1"/>@break
        @case('clipboard')<rect x="5" y="5" width="14" height="16" rx="2"/><rect x="9" y="3" width="6" height="4" rx="1" fill="var(--icon-bg, transparent)"/><path d="m9 14 2 2 4-4"/>@break
        @case('chart')<path d="M4 4v16h16M8 15l4-5 3 2 5-6"/>@break
        @case('layers')<path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5"/>@break
        @case('spark')<path d="M12 2.5 14.4 9.6 21.5 12l-7.1 2.4-2.4 7.1-2.4-7.1L2.5 12l7.1-2.4L12 2.5Z"/>@break
        @case('bell')<path d="M5 9a7 7 0 0 1 14 0c0 5 2 6 2 7H3c0-1 2-2 2-7Zm4 10a3 3 0 0 0 6 0"/>@break
        @case('file')<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8l-5-5Zm0 0v5h5M8 12h8m-8 4h6"/>@break
        @case('settings')<path d="M4 6h16M4 12h16M4 18h16"/><circle cx="9" cy="6" r="2" fill="var(--icon-bg, white)"/><circle cx="15" cy="12" r="2" fill="var(--icon-bg, white)"/><circle cx="8" cy="18" r="2" fill="var(--icon-bg, white)"/>@break
        @case('users')<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2m1-15a3 3 0 0 1 0 6m5 9v-2a4 4 0 0 0-3-4"/>@break
        @case('shield')<path d="M12 3 4.5 6v5a10 10 0 0 0 7.5 10 10 10 0 0 0 7.5-10V6L12 3Z"/><path d="m9 12 2 2 4-4"/>@break
        @case('arrow')<path d="M4 12h15m-5-5 5 5-5 5"/>@break
        @case('diagonal')<path d="M6 18 18 6M8 6h10v10"/>@break
        @case('plus')<path d="M12 5v14M5 12h14"/>@break
        @case('search')<circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 5 5"/>@break
        @case('calendar')<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4m8-4v4M4 10h16"/>@break
        @case('clock')<circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3 2"/>@break
        @case('alert')<path d="M10.6 4.5 3 18a1.2 1.2 0 0 0 1.1 1.8h15.8A1.2 1.2 0 0 0 21 18L13.4 4.5a1.6 1.6 0 0 0-2.8 0Z"/><path d="M12 9v4.5m0 2.8h.01"/>@break
        @case('logout')<path d="M11 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h6m2-12 4 4-4 4m-4-4h11"/>@break
        @case('menu')<path d="M4 6h16M4 12h16M4 18h16"/>@break
        @case('chevron')<path d="m9 6 6 6-6 6"/>@break
        @case('refresh')<path d="M20 7v5h-5m5 0a8 8 0 1 0-2.2 5.5"/>@break
        @case('check')<path d="m5 12 4 4 10-10"/>@break
        @case('trend')<path d="m4 17 6-6 4 4 6-8m-5 0h5v5"/>@break
        @case('download')<path d="M12 3v12m-4-4 4 4 4-4M4 16v4h16v-4"/>@break
        @case('close')<path d="m6 6 12 12M18 6 6 18"/>@break
        @case('eye')<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/>@break
    @endswitch
</svg>
