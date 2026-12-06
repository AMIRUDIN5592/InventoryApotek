/**
 * Skrip antarmuka utama Aplikasi Persediaan Apotek Tobat Farma Dua.
 * Mencakup: navigasi responsif mobile, toggle kata sandi, proteksi double-submit form,
 * inisialisasi Select2 global, DataTables server-side & client-side, form mutasi dinamis,
 * editor baris PO/opname dinamis, cetak halaman, dan dropdown lonceng peringatan.
 */

// 1. Navigasi Sidebar Responsif (Mobile Drawer & Focus Trap)
const trigger = document.querySelector('[data-menu-open]');
const backdrop = document.querySelector('[data-menu-close]');
const sidebar = document.querySelector('#navigation');
const workspace = document.querySelector('.workspace');
const mobile = window.matchMedia('(max-width: 860px)');

function closeMenu() {
    document.body.classList.remove('menu-open');
    if (!trigger || !backdrop) return;
    trigger.setAttribute('aria-expanded', 'false');
    backdrop.hidden = true;
    workspace.inert = false;
    trigger.focus();
}

trigger?.addEventListener('click', () => {
    if (document.body.classList.contains('menu-open')) {
        closeMenu();
        return;
    }
    document.body.classList.add('menu-open');
    trigger.setAttribute('aria-expanded', 'true');
    backdrop.hidden = false;
    workspace.inert = true;
    requestAnimationFrame(() => {
        if (!document.body.classList.contains('menu-open')) return;
        const firstLink = sidebar.querySelector('[aria-current=page]') ?? sidebar.querySelector('nav a');
        firstLink?.focus();
    });
});
backdrop?.addEventListener('click', closeMenu);
mobile.addEventListener('change', () => {
    if (!mobile.matches && document.body.classList.contains('menu-open')) closeMenu();
});
document.addEventListener('keydown', event => {
    if (!document.body.classList.contains('menu-open')) return;
    if (event.key === 'Escape') closeMenu();
    if (event.key !== 'Tab') return;
    const focusable = Array.from(sidebar.querySelectorAll('a[href], button')).filter(el => !el.disabled);
    const start = focusable[0];
    const end = focusable.at(-1);
    if (!sidebar.contains(document.activeElement) || (!event.shiftKey && document.activeElement === end) || (event.shiftKey && document.activeElement === start)) {
        event.preventDefault();
        (event.shiftKey ? end : start).focus();
    }
});

// 2. Toggle Tampilkan/Sembunyikan Kata Sandi pada Halaman Masuk
document.querySelectorAll('[data-password]').forEach(button => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.password);
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.setAttribute('aria-label', visible ? 'Sembunyikan kata sandi' : 'Lihat kata sandi');
    });
});

// 3. Proteksi Double-Submit (Aria-Busy) pada Form Aksi Kritis
document.querySelectorAll('form[data-busy]').forEach(form => {
    form.addEventListener('submit', event => {
        if (form.getAttribute('aria-busy') === 'true') {
            event.preventDefault();
            return;
        }
        form.setAttribute('aria-busy', 'true');
        if (event.submitter && !event.submitter.name) {
            event.submitter.disabled = true;
            event.submitter.append(' · Memproses');
        }
    });
});
window.addEventListener('pageshow', event => {
    if (event.persisted) document.querySelectorAll('form[aria-busy=true]').forEach(form => {
        form.removeAttribute('aria-busy');
        form.querySelectorAll('button:disabled').forEach(button => { button.disabled = false; });
    });
});

// 4. Konfigurasi Bahasa Indonesia & Inisialisasi Select2 Global (CRUD + Filter Pencarian)
const select2Language = {
    errorLoading: () => 'Hasil tidak dapat dimuat.',
    inputTooLong: args => `Hapus ${args.input.length - args.maximum} karakter.`,
    inputTooShort: args => `Ketik minimal ${args.minimum - args.input.length} karakter.`,
    loadingMore: () => 'Memuat lebih banyak hasil…',
    maximumSelected: args => `Maksimal ${args.maximum} pilihan.`,
    noResults: () => 'Data tidak ditemukan',
    searching: () => 'Mencari…',
    removeAllItems: () => 'Hapus semua pilihan',
    removeItem: () => 'Hapus pilihan',
};

function initSelect2(root = document) {
    if (!window.jQuery || !window.jQuery.fn?.select2) return;
    const $ = window.jQuery;
    let seq = Number(document.body.dataset.select2Seq || 0);
    root.querySelectorAll('select:not([data-no-select2]):not(.dt-input)').forEach(select => {
        if (select.closest('.dt-container')) return;
        const $select = $(select);
        if ($select.hasClass('select2-hidden-accessible')) return;
        const emptyOption = Array.from(select.options).find(option => option.value === '');
        const placeholder = select.dataset.placeholder || emptyOption?.textContent?.trim() || 'Pilih opsi';
        const allowClear = !select.multiple && !select.required && Boolean(emptyOption);

        $select.select2({
            width: '100%',
            placeholder,
            allowClear,
            minimumResultsForSearch: 0,
            language: select2Language,
            matcher: (params, data) => {
                if (data.element?.hidden) return null;
                const term = (params.term || '').trim().toLowerCase();
                if (!term) return data;
                return (data.text || '').toLowerCase().includes(term) ? data : null;
            },
            templateResult: data => {
                if (data.element?.hidden) return null;
                return data.text;
            },
        });

        // Prevent wrapping <label> from activating the hidden native <select> popup (macOS/Safari/Chrome).
        const label = select.closest('label');
        const container = $select.data('select2')?.$container?.[0];
        if (label && container) {
            seq += 1;
            const targetId = container.id || `s2-wrap-${seq}`;
            container.id = targetId;
            label.setAttribute('for', targetId);
            if (!label.dataset.select2LabelBound) {
                label.dataset.select2LabelBound = 'true';
                label.addEventListener('click', event => {
                    if (event.target.closest('.select2-container')) return;
                    event.preventDefault();
                    if (!select.disabled) $select.select2('open');
                });
            }
        }

        $select.on('select2:select select2:unselect select2:clear', () => {
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
    document.body.dataset.select2Seq = String(seq);
}

if (window.jQuery) {
    window.jQuery(document).on('select2:open', () => {
        const searchField = document.querySelector('.select2-container--open .select2-search__field');
        searchField?.focus();
    });
}

initSelect2(document);

// 5. Konfigurasi Bahasa Indonesia & Inisialisasi DataTables (Server-Side AJAX + Client-Side)
const dataTableLanguage = {
    emptyTable: 'Tidak ada data yang tersedia',
    info: 'Menampilkan _START_–_END_ dari _TOTAL_ data',
    infoEmpty: 'Menampilkan 0 data',
    infoFiltered: '(disaring dari _MAX_ total data)',
    lengthMenu: 'Tampilkan _MENU_ data',
    loadingRecords: 'Memuat data…',
    processing: 'Memuat data…',
    search: 'Cari cepat:',
    searchPlaceholder: 'Ketik kata kunci…',
    zeroRecords: 'Data tidak ditemukan',
    paginate: {
        first: 'Awal',
        last: 'Akhir',
        next: 'Berikutnya',
        previous: 'Sebelumnya',
    },
};

function initDataTables() {
    if (!window.jQuery || !window.jQuery.fn?.DataTable) return;
    const $ = window.jQuery;

    document.querySelectorAll('table[data-dt-server]').forEach(table => {
        if ($.fn.DataTable.isDataTable(table)) return;
        const url = table.dataset.dtServer;
        const total = Number(table.dataset.dtTotal ?? 0);
        const filtered = Number(table.dataset.dtFiltered ?? total);
        const pageLength = Number(table.dataset.dtLength ?? 15);
        const panel = table.closest('.panel');
        const filterForm = panel?.querySelector('form.filterbar');
        const fullReloadOnFilter = filterForm?.hasAttribute('data-dt-full-reload') ?? false;

        const columnDefs = Array.from(table.querySelectorAll('thead th')).map((th, index) => {
            const def = { targets: index };
            if (th.dataset.orderable === 'false') def.orderable = false;
            const classes = [];
            if (th.classList.contains('numeric')) classes.push('numeric');
            if (th.dataset.cellClass) classes.push(...th.dataset.cellClass.split(' ').filter(Boolean));
            if (classes.length) def.className = classes.join(' ');
            return def;
        });

        const dt = $(table).DataTable({
            serverSide: true,
            processing: true,
            deferLoading: [filtered, total],
            pageLength,
            lengthMenu: [10, 15, 25, 50, 100],
            order: [],
            autoWidth: false,
            columnDefs,
            language: dataTableLanguage,
            ajax: {
                url,
                type: 'GET',
                data: payload => {
                    payload.dt = 1;
                    if (filterForm) {
                        const formData = new FormData(filterForm);
                        for (const [key, value] of formData.entries()) {
                            payload[key] = value;
                        }
                    }
                },
            },
        });

        panel?.classList.add('dt-ready');

        if (filterForm && !fullReloadOnFilter) {
            filterForm.addEventListener('submit', event => {
                event.preventDefault();
                dt.ajax.reload();
            });
            filterForm.addEventListener('change', event => {
                const target = event.target;
                if (target.matches('select, input[type="date"]')) {
                    if (target.hasAttribute('data-dt-reload-page')) {
                        filterForm.submit();
                        return;
                    }
                    dt.ajax.reload();
                }
            });
        }
    });

    document.querySelectorAll('table[data-dt-client]').forEach(table => {
        if ($.fn.DataTable.isDataTable(table)) return;
        const rowCount = table.querySelectorAll('tbody tr').length;
        const pageLength = Number(table.dataset.dtLength ?? 15);
        const compact = table.dataset.dtClient === 'compact';
        const columnDefs = Array.from(table.querySelectorAll('thead th')).map((th, index) => {
            const def = { targets: index };
            if (th.dataset.orderable === 'false') def.orderable = false;
            if (th.classList.contains('numeric')) def.className = 'numeric';
            return def;
        });

        $(table).DataTable({
            serverSide: false,
            paging: !compact && rowCount > pageLength,
            searching: !compact,
            info: !compact,
            pageLength,
            lengthMenu: [10, 15, 25, 50, 100],
            order: [],
            autoWidth: false,
            columnDefs,
            language: dataTableLanguage,
        });
    });
}

initDataTables();

// 6. Logika Form Mutasi Stok Dinamis (Visibilitas Field per Jenis Mutasi & Filter Relasi Obat/Distributor)
const movementForm = document.querySelector('[data-movement]');
if (movementForm) {
    const fields = movementForm.elements;
    let updating = false;
    const update = () => {
        if (updating) return;
        updating = true;
        try {
            for (const region of movementForm.querySelectorAll('[data-modes]')) {
                const shown = region.dataset.modes.split(' ').includes(fields.type.value);
                region.hidden = !shown;
                region.querySelectorAll('input, select, textarea').forEach(field => {
                    field.disabled = !shown;
                    if (field.tagName === 'SELECT' && window.jQuery?.(field).hasClass('select2-hidden-accessible')) {
                        window.jQuery(field).prop('disabled', !shown).trigger('change.select2');
                    }
                });
            }
            for (const option of fields.unit_id.options) {
                if (!option.value) continue;
                option.hidden = Boolean(fields.medicine_id.value) && !option.dataset.medicine.split(' ').includes(fields.medicine_id.value);
                option.disabled = option.hidden;
            }
            for (const name of ['batch_id', 'purchase_line_id']) {
                for (const option of fields[name].options) {
                    if (!option.value) continue;
                    const matchingItem = !fields.medicine_id.value || option.dataset.medicine === fields.medicine_id.value;
                    const matchingSupplier = name !== 'purchase_line_id' || !fields.supplier_id.value || option.dataset.supplier === fields.supplier_id.value;
                    option.disabled = !(matchingItem && matchingSupplier);
                    option.hidden = option.disabled;
                }
            }
            for (const name of ['unit_id', 'batch_id', 'purchase_line_id']) {
                if (fields[name].selectedOptions[0]?.disabled) fields[name].value = '';
                if (window.jQuery?.(fields[name]).hasClass('select2-hidden-accessible')) {
                    window.jQuery(fields[name]).trigger('change.select2');
                }
            }
        } finally {
            updating = false;
        }
    };
    movementForm.addEventListener('change', update);
    update();
}

// 7. Editor Baris Dinamis untuk Form Purchase Order & Stock Opname (Tambah/Hapus Baris + Re-init Select2)
for (const editor of document.querySelectorAll('[data-line-editor]')) {
    const template = editor.querySelector('template');
    let nextIndex = editor.querySelectorAll('[data-line]').length;
    editor.addEventListener('click', event => {
        const add = event.target.closest('[data-add-line]');
        if (add) {
            const fragment = template.content.cloneNode(true);
            fragment.querySelectorAll('[name]').forEach(field => {
                field.name = field.name.replace('__INDEX__', String(nextIndex));
            });
            nextIndex += 1;
            const row = fragment.querySelector('[data-line]');
            const first = fragment.querySelector('select, input');
            editor.querySelector('.line-items').append(fragment);
            if (row) initSelect2(row);
            if (first?.tagName === 'SELECT' && window.jQuery?.(first).hasClass('select2-hidden-accessible')) {
                window.jQuery(first).select2('focus');
            } else {
                first?.focus();
            }
        }
        const remove = event.target.closest('[data-remove-line]');
        if (remove && editor.querySelectorAll('[data-line]').length > 1) {
            const row = remove.closest('[data-line]');
            if (window.jQuery) {
                row.querySelectorAll('select').forEach(select => {
                    const $select = window.jQuery(select);
                    if ($select.hasClass('select2-hidden-accessible')) $select.select2('destroy');
                });
            }
            row.remove();
            editor.querySelector('[data-add-line]').focus();
        }
    });
}
// 8. Tombol Cetak Halaman Laporan
document.querySelectorAll('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));

// 9. Dropdown Ringkasan Peringatan pada Lonceng Topbar (Klik Buka/Tutup, Klik Luar, & Tombol Escape)
const notifMenu = document.querySelector('[data-notif-menu]');
if (notifMenu) {
    const toggle = notifMenu.querySelector('[data-notif-toggle]');
    const popover = notifMenu.querySelector('[data-notif-popover]');
    const closeNotif = (returnFocus = false) => {
        if (!popover || popover.hidden) return;
        popover.hidden = true;
        toggle?.setAttribute('aria-expanded', 'false');
        if (returnFocus) toggle?.focus();
    };
    toggle?.addEventListener('click', event => {
        event.stopPropagation();
        const opening = popover.hidden;
        popover.hidden = !opening;
        toggle.setAttribute('aria-expanded', String(opening));
    });
    document.addEventListener('click', event => {
        if (!notifMenu.contains(event.target)) closeNotif();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') closeNotif(true);
    });
}
