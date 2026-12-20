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
        const appliedFilters = fullReloadOnFilter ? new FormData(filterForm) : null;
        const exportLink = table.dataset.dtExport ? document.getElementById(table.dataset.dtExport) : null;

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
                        const formData = appliedFilters ?? new FormData(filterForm);
                        for (const [key, value] of formData.entries()) {
                            payload[key] = value;
                        }
                    }
                },
            },
        });

        panel?.classList.add('dt-ready');
        if (exportLink) {
            const exportUrl = new URL(exportLink.href);
            dt.on('draw', () => {
                const search = dt.search();
                if (search) {
                    exportUrl.searchParams.set('search[value]', search);
                } else {
                    exportUrl.searchParams.delete('search[value]');
                }
                exportLink.href = exportUrl.href;
            });
        }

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

// 6. Logika Form Mutasi Stok Dinamis (Visibilitas Field, Auto-Fill, Pratinjau Konversi Satuan, & Validasi Batas)
const fmtNum = n => new Intl.NumberFormat('id-ID').format(n);

const movementForm = document.querySelector('[data-movement]');
if (movementForm) {
    const fields = movementForm.elements;
    const medicineMeta = JSON.parse(movementForm.dataset.medicineMeta || '{}');
    const tomorrow = movementForm.dataset.tomorrow || '';
    const summaryBox = movementForm.querySelector('[data-movement-summary]');
    const unitHelp = movementForm.querySelector('[data-unit-help]');
    const qtyPreview = movementForm.querySelector('[data-qty-preview]');
    const expiryHelp = movementForm.querySelector('[data-expiry-help]');
    const fillRemainingBtn = movementForm.querySelector('[data-fill-remaining]');
    const genRefBtn = movementForm.querySelector('[data-gen-ref]');
    let updating = false;
    let currentLimit = null;
    const strongText = text => {
        const element = document.createElement('strong');
        element.textContent = text;
        return element;
    };

    const refreshSelect2 = el => {
        if (el?.tagName === 'SELECT' && window.jQuery?.(el).hasClass('select2-hidden-accessible')) {
            window.jQuery(el).trigger('change.select2');
        }
    };

    const updatePreview = () => {
        const meta = medicineMeta[fields.medicine_id.value];
        const unitId = Number(fields.unit_id.value || 0);
        const factor = meta?.factors?.[unitId] ?? 1;
        const unitOpt = fields.unit_id.selectedOptions[0];
        const unitLabel = unitOpt?.dataset.baseLabel || meta?.baseUnit || '';
        const qty = Number(fields.quantity.value || 0);
        const baseQty = qty > 0 ? qty * factor : 0;
        const type = fields.type.value;

        currentLimit = null;
        let limitLabel = '';
        const summaryParts = [];

        if (meta) {
            const convText = Object.entries(meta.factors)
                .map(([uid, f]) => {
                    const opt = Array.from(fields.unit_id.options).find(o => Number(o.value) === Number(uid));
                    const name = opt?.dataset.baseLabel || meta.baseUnit;
                    return f === 1 ? `${name} (×1)` : `${name} (×${fmtNum(f)})`;
                })
                .join(' · ');
            if (unitHelp) unitHelp.textContent = `Satuan tersedia: ${convText}`;
        } else if (unitHelp) {
            unitHelp.textContent = 'Pilih obat terlebih dahulu untuk melihat faktor konversi.';
        }

        if (type === 'receipt' && fields.purchase_line_id.value) {
            const poOpt = fields.purchase_line_id.selectedOptions[0];
            const rem = Number(poOpt?.dataset.remaining || 0);
            const poNum = poOpt?.dataset.poNumber || 'PO';
            currentLimit = rem;
            limitLabel = `sisa pesanan ${poNum}`;
            if (meta) {
                const eqList = Object.entries(meta.factors)
                    .filter(([, f]) => f > 1 && rem >= f)
                    .map(([uid, f]) => {
                        const opt = Array.from(fields.unit_id.options).find(o => Number(o.value) === Number(uid));
                        return `${fmtNum(Math.floor(rem / f))} ${opt?.dataset.baseLabel || ''}`;
                    });
                summaryParts.push(strongText(`Penerimaan ${poNum}`), ` · ${meta.name} · Sisa pesanan: `,
                    strongText(`${fmtNum(rem)} ${meta.baseUnit}`));
                if (eqList.length) summaryParts.push(` (maks. ${eqList.join(' / ')})`);
            }
        } else if (type === 'issue' && meta) {
            currentLimit = meta.available;
            limitLabel = 'stok layak tersedia';
            summaryParts.push(strongText('Pengeluaran FEFO'), ` · ${meta.name} · Stok layak tersedia: `,
                strongText(`${fmtNum(meta.available)} ${meta.baseUnit}`));
        } else if (['return', 'damage', 'disposal'].includes(type) && fields.batch_id.value) {
            const bOpt = fields.batch_id.selectedOptions[0];
            const bal = Number(bOpt?.dataset.balance || 0);
            currentLimit = bal;
            limitLabel = 'saldo batch terpilih';
            if (meta) {
                summaryParts.push(strongText(meta.name), ' · Saldo batch terpilih: ',
                    strongText(`${fmtNum(bal)} ${meta.baseUnit}`));
            }
        }

        const maxInUnit = currentLimit !== null ? Math.floor(currentLimit / factor) : null;
        if (fillRemainingBtn) {
            fillRemainingBtn.hidden = maxInUnit === null || maxInUnit <= 0;
            if (!fillRemainingBtn.hidden) {
                fillRemainingBtn.textContent = `Isi ${fmtNum(maxInUnit)}`;
            }
        }

        const exceeds = currentLimit !== null && baseQty > currentLimit;
        if (fields.quantity) {
            if (exceeds && meta) {
                fields.quantity.setCustomValidity(`Jumlah ${fmtNum(baseQty)} ${meta.baseUnit} melebihi ${limitLabel} (${fmtNum(currentLimit)} ${meta.baseUnit}). Maksimal ${fmtNum(maxInUnit)} ${unitLabel}.`);
            } else {
                fields.quantity.setCustomValidity('');
            }
        }

        if (qtyPreview) {
            if (qty > 0 && meta) {
                const detail = factor > 1
                    ? `${fmtNum(qty)} ${unitLabel} × ${fmtNum(factor)} = ${fmtNum(baseQty)} ${meta.baseUnit}`
                    : `${fmtNum(baseQty)} ${meta.baseUnit}`;
                if (exceeds) {
                    qtyPreview.textContent = `⚠ ${detail} — melebihi ${limitLabel} (${fmtNum(currentLimit)} ${meta.baseUnit}). Maksimal ${fmtNum(maxInUnit)} ${unitLabel}.`;
                    qtyPreview.className = 'label-help is-error-text';
                } else {
                    qtyPreview.textContent = `✓ Total satuan dasar: ${detail}${currentLimit !== null ? ` (batas ${fmtNum(currentLimit)} ${meta.baseUnit})` : ''}`;
                    qtyPreview.className = 'label-help is-good-text';
                }
            } else {
                qtyPreview.textContent = maxInUnit !== null && meta ? `Maksimal input saat ini: ${fmtNum(maxInUnit)} ${unitLabel || meta.baseUnit} (${fmtNum(currentLimit)} ${meta.baseUnit}).` : '';
                qtyPreview.className = 'label-help';
            }
        }

        if (summaryBox) {
            if (summaryParts.length) {
                summaryBox.hidden = false;
                if (exceeds && meta) {
                    summaryParts.push(' · ', strongText(`Melebihi batas! Maksimal ${fmtNum(maxInUnit)} ${unitLabel}.`));
                }
                summaryBox.replaceChildren(...summaryParts);
                summaryBox.className = `live-hint ${exceeds ? 'is-error' : 'is-good'}`;
            } else {
                summaryBox.hidden = true;
            }
        }
    };

    const update = event => {
        if (updating) return;
        updating = true;
        try {
            // Jika pengguna langsung memilih baris PO, otomatis selaraskan obat & distributor.
            if (event?.target === fields.purchase_line_id && fields.purchase_line_id.value) {
                const poOpt = fields.purchase_line_id.selectedOptions[0];
                if (poOpt?.dataset.medicine && fields.medicine_id.value !== poOpt.dataset.medicine) {
                    fields.medicine_id.value = poOpt.dataset.medicine;
                    refreshSelect2(fields.medicine_id);
                }
                if (poOpt?.dataset.supplier && fields.supplier_id.value !== poOpt.dataset.supplier) {
                    fields.supplier_id.value = poOpt.dataset.supplier;
                    refreshSelect2(fields.supplier_id);
                }
            }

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

            // Atur batas minimal tanggal kedaluwarsa untuk status Layak
            if (fields.expires_on && !fields.expires_on.disabled) {
                const eligible = fields.eligibility.value === 'eligible';
                if (eligible && tomorrow) {
                    fields.expires_on.min = tomorrow;
                } else {
                    fields.expires_on.removeAttribute('min');
                }
                if (expiryHelp) {
                    expiryHelp.textContent = eligible
                        ? 'Untuk status Layak, tanggal harus setelah hari ini.'
                        : 'Status Karantina mengizinkan tanggal kedaluwarsa hari ini atau sudah lewat.';
                }
            }

            const meta = medicineMeta[fields.medicine_id.value];
            for (const option of fields.unit_id.options) {
                if (!option.value) continue;
                const matches = !fields.medicine_id.value || option.dataset.medicine.split(' ').includes(fields.medicine_id.value);
                option.hidden = !matches;
                option.disabled = !matches;
                const baseLabel = option.dataset.baseLabel || option.textContent;
                if (meta && matches) {
                    const f = meta.factors[Number(option.value)] ?? 1;
                    option.textContent = f === 1 ? `${baseLabel} (satuan dasar)` : `${baseLabel} (×${fmtNum(f)} ${meta.baseUnit})`;
                } else {
                    option.textContent = baseLabel;
                }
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
            }

            // Otomatis pilih satuan dasar obat jika satuan input belum dipilih.
            if (meta && !fields.unit_id.value) {
                fields.unit_id.value = String(meta.baseUnitId);
            }

            for (const name of ['unit_id', 'batch_id', 'purchase_line_id']) {
                refreshSelect2(fields[name]);
            }

            // Jika pengguna baru memilih baris PO dan jumlah masih kosong, isi otomatis sisa PO.
            if (event?.target === fields.purchase_line_id && fields.purchase_line_id.value && !fields.quantity.value) {
                const rem = Number(fields.purchase_line_id.selectedOptions[0]?.dataset.remaining || 0);
                const factor = meta?.factors?.[Number(fields.unit_id.value)] ?? 1;
                const suggested = Math.floor(rem / factor);
                if (suggested > 0) fields.quantity.value = String(suggested);
            }

            updatePreview();
        } finally {
            updating = false;
        }
    };

    fillRemainingBtn?.addEventListener('click', () => {
        const meta = medicineMeta[fields.medicine_id.value];
        const factor = meta?.factors?.[Number(fields.unit_id.value)] ?? 1;
        if (currentLimit !== null && currentLimit > 0) {
            const val = Math.floor(currentLimit / factor);
            if (val > 0) {
                fields.quantity.value = String(val);
                updatePreview();
                fields.quantity.focus();
            }
        }
    });

    genRefBtn?.addEventListener('click', () => {
        const prefixMap = { receipt: 'FAK', issue: 'OUT', opening: 'OPEN', return: 'RET', damage: 'DMG', disposal: 'DSP' };
        const prefix = prefixMap[fields.type.value] || 'MUT';
        const d = new Date();
        const stamp = `${d.getFullYear()}${String(d.getMonth() + 1).padStart(2, '0')}${String(d.getDate()).padStart(2, '0')}`;
        const rand = String(Math.floor(100 + Math.random() * 900));
        fields.reference.value = `${prefix}-${stamp}-${rand}`;
        fields.reference.focus();
    });

    movementForm.addEventListener('change', update);
    movementForm.addEventListener('input', updatePreview);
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
            editor.dispatchEvent(new Event('change', { bubbles: true }));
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
            editor.dispatchEvent(new Event('change', { bubbles: true }));
            editor.querySelector('[data-add-line]').focus();
        }
    });
}

// 8. Guard Form Purchase Order (Filter Obat per Distributor, Konversi Kemasan, & Deteksi Duplikat)
const purchaseForm = document.querySelector('[data-purchase-form]');
if (purchaseForm) {
    const supplierSelect = purchaseForm.querySelector('select[name="supplier_id"]');
    const syncPurchaseLines = () => {
        const supplierId = supplierSelect?.value || '';
        const rows = Array.from(purchaseForm.querySelectorAll('[data-line]'));
        const seen = new Set();

        rows.forEach(row => {
            const medSelect = row.querySelector('select[name*="[medicine_id]"]');
            const qtyInput = row.querySelector('input[name*="[quantity]"]');
            const hint = row.querySelector('[data-po-line-hint]');
            if (!medSelect) return;

            for (const opt of medSelect.options) {
                if (!opt.value) continue;
                const sups = (opt.dataset.suppliers || '').split(' ').filter(Boolean);
                const ok = !supplierId || sups.includes(supplierId);
                opt.hidden = !ok;
                opt.disabled = !ok;
            }
            if (medSelect.selectedOptions[0]?.disabled) {
                medSelect.value = '';
            }
            if (window.jQuery?.(medSelect).hasClass('select2-hidden-accessible')) {
                window.jQuery(medSelect).trigger('change.select2');
            }

            const selectedOpt = medSelect.selectedOptions[0];
            const duplicate = medSelect.value && seen.has(medSelect.value);
            if (medSelect.value) seen.add(medSelect.value);
            medSelect.setCustomValidity(duplicate ? 'Obat yang sama sudah dipilih pada baris lain.' : '');

            if (hint) {
                if (duplicate) {
                    hint.textContent = '⚠ Obat ini sudah dipilih di baris lain.';
                    hint.className = 'label-help is-error-text';
                } else if (selectedOpt?.value) {
                    const unit = selectedOpt.dataset.unit || '';
                    const qty = Number(qtyInput?.value || 0);
                    const convs = JSON.parse(selectedOpt.dataset.conversions || '[]');
                    if (qty > 0 && convs.length) {
                        const eq = convs.map(c => `${(qty / c.factor).toLocaleString('id-ID', { maximumFractionDigits: 2 })} ${c.name} (×${fmtNum(c.factor)})`).join(' · ');
                        hint.textContent = `= ${fmtNum(qty)} ${unit} (${eq})`;
                        hint.className = 'label-help is-good-text';
                    } else {
                        hint.textContent = unit ? `Satuan dasar: ${unit}` : '';
                        hint.className = 'label-help';
                    }
                } else {
                    hint.textContent = supplierId ? 'Hanya menampilkan obat yang terhubung ke distributor terpilih.' : 'Pilih distributor dahulu agar daftar obat tersaring.';
                    hint.className = 'label-help';
                }
            }
        });
    };
    purchaseForm.addEventListener('change', syncPurchaseLines);
    purchaseForm.addEventListener('input', syncPurchaseLines);
    syncPurchaseLines();
}

// 9. Guard Form Stock Opname (Tampilkan Selisih Sistem vs Fisik & Cegah Batch Duplikat)
const opnameForm = document.querySelector('[data-opname-form]');
if (opnameForm) {
    const syncOpnameLines = () => {
        const rows = Array.from(opnameForm.querySelectorAll('[data-line]'));
        const seen = new Set();
        rows.forEach(row => {
            const batchSelect = row.querySelector('select[name*="[batch_id]"]');
            const physInput = row.querySelector('input[name*="[physical]"]');
            const diffEl = row.querySelector('[data-opname-diff]');
            if (!batchSelect || !diffEl) return;

            const duplicate = batchSelect.value && seen.has(batchSelect.value);
            if (batchSelect.value) seen.add(batchSelect.value);
            batchSelect.setCustomValidity(duplicate ? 'Batch yang sama tidak boleh dipilih dua kali.' : '');

            const opt = batchSelect.selectedOptions[0];
            if (duplicate) {
                diffEl.textContent = '⚠ Batch ini sudah dipilih di baris lain.';
                diffEl.className = 'label-help is-error-text';
            } else if (opt?.value && physInput?.value !== '') {
                const sys = Number(opt.dataset.balance || 0);
                const phys = Number(physInput.value || 0);
                const unit = opt.dataset.unit || '';
                const delta = phys - sys;
                if (delta === 0) {
                    diffEl.textContent = `✓ Sesuai saldo sistem (${fmtNum(sys)} ${unit})`;
                    diffEl.className = 'label-help is-good-text';
                } else {
                    diffEl.textContent = `Selisih ${delta > 0 ? '+' : ''}${fmtNum(delta)} ${unit} (sistem ${fmtNum(sys)} → fisik ${fmtNum(phys)})`;
                    diffEl.className = 'label-help is-warn-text';
                }
            } else if (opt?.value) {
                diffEl.textContent = `Saldo sistem saat ini: ${fmtNum(Number(opt.dataset.balance || 0))} ${opt.dataset.unit || ''}`;
                diffEl.className = 'label-help';
            } else {
                diffEl.textContent = '';
                diffEl.className = 'label-help';
            }
        });
    };
    opnameForm.addEventListener('change', syncOpnameLines);
    opnameForm.addEventListener('input', syncOpnameLines);
    syncOpnameLines();
}

// 10. Guard Form Master Data (Auto-Uppercase Kode & Kunci Konversi untuk Satuan Dasar)
const masterForm = document.querySelector('[data-master-form]');
if (masterForm) {
    masterForm.querySelectorAll('[data-uppercase]').forEach(input => {
        input.addEventListener('input', () => {
            const pos = input.selectionStart;
            input.value = input.value.toUpperCase().replace(/\s+/g, '-');
            if (pos !== null) input.setSelectionRange(pos, pos);
        });
    });
    const baseUnitSelect = masterForm.querySelector('select[name="unit_id"]');
    const syncConversions = () => {
        if (!baseUnitSelect) return;
        const baseId = baseUnitSelect.value;
        masterForm.querySelectorAll('[data-conversion-unit]').forEach(input => {
            const isBase = baseId !== '' && input.dataset.conversionUnit === baseId;
            input.disabled = isBase;
            if (isBase) input.value = '';
            const help = masterForm.querySelector(`[data-conversion-help="${input.dataset.conversionUnit}"]`);
            if (help) help.textContent = isBase ? 'Satuan dasar (otomatis ×1, tidak perlu diisi).' : '';
        });
    };
    baseUnitSelect?.addEventListener('change', syncConversions);
    syncConversions();

    const buyInput = masterForm.querySelector('input[name="purchase_price"]');
    const sellInput = masterForm.querySelector('input[name="selling_price"]');
    const priceHint = masterForm.querySelector('[data-price-hint]');
    const syncPrices = () => {
        if (!buyInput || !sellInput || !priceHint) return;
        const buy = Number(buyInput.value || 0);
        const sell = Number(sellInput.value || 0);
        if (buy > 0 && sell > 0 && sell < buy) {
            priceHint.textContent = `⚠ Harga jual (Rp ${fmtNum(sell)}) lebih rendah dari harga beli (Rp ${fmtNum(buy)}).`;
            priceHint.className = 'label-help is-warn-text';
        } else if (buy > 0 && sell >= buy) {
            const margin = sell - buy;
            priceHint.textContent = `✓ Margin: Rp ${fmtNum(margin)} (${Math.round((margin / buy) * 100)}%)`;
            priceHint.className = 'label-help is-good-text';
        } else {
            priceHint.textContent = '';
            priceHint.className = 'label-help';
        }
    };
    buyInput?.addEventListener('input', syncPrices);
    sellInput?.addEventListener('input', syncPrices);
    syncPrices();
}

// 11. Guard Form Pengguna (Validasi Panjang & Kecocokan Konfirmasi Kata Sandi Secara Langsung)
const userForm = document.querySelector('[data-user-form]');
if (userForm) {
    const pass = userForm.querySelector('input[name="password"]');
    const confirm = userForm.querySelector('input[name="password_confirmation"]');
    const lenEl = userForm.querySelector('[data-password-len]');
    const matchEl = userForm.querySelector('[data-password-match]');
    const syncPasswords = () => {
        if (!pass || !confirm) return;
        const val = pass.value;
        const cval = confirm.value;
        if (lenEl && val.length > 0) {
            if (val.length < 12) {
                lenEl.textContent = `Minimal 12 karakter (saat ini ${val.length}/12).`;
                lenEl.className = 'label-help is-error-text';
            } else {
                lenEl.textContent = `✓ Panjang kata sandi memadai (${val.length} karakter).`;
                lenEl.className = 'label-help is-good-text';
            }
        }
        if (matchEl) {
            if (val.length === 0 && cval.length === 0) {
                matchEl.textContent = '';
                confirm.setCustomValidity('');
            } else if (val === cval) {
                matchEl.textContent = '✓ Konfirmasi kata sandi cocok.';
                matchEl.className = 'label-help is-good-text';
                confirm.setCustomValidity('');
            } else {
                matchEl.textContent = '⚠ Konfirmasi kata sandi belum sama.';
                matchEl.className = 'label-help is-error-text';
                confirm.setCustomValidity('Konfirmasi kata sandi harus sama dengan kata sandi.');
            }
        }
    };
    pass?.addEventListener('input', syncPasswords);
    confirm?.addEventListener('input', syncPasswords);
}

// 12. Guard Form Parameter Metode (Cek H minimum <= Periode & DTE Kritis < Tinggi < Dini)
const parameterForm = document.querySelector('[data-parameter-form]');
if (parameterForm) {
    const hint = parameterForm.querySelector('[data-parameter-hint]');
    const syncParameters = () => {
        const period = Number(parameterForm.elements.period?.value || 0);
        const minAvail = Number(parameterForm.elements.minimum_available?.value || 0);
        const crit = Number(parameterForm.elements.dte_critical?.value || 0);
        const high = Number(parameterForm.elements.dte_high?.value || 0);
        const early = Number(parameterForm.elements.dte_early?.value || 0);
        const issues = [];
        if (minAvail > period) issues.push(`H minimum (${minAvail}) tidak boleh melebihi Periode (${period}).`);
        if (crit >= high) issues.push(`DTE kritis (${crit}) harus lebih kecil dari DTE tinggi (${high}).`);
        if (high >= early) issues.push(`DTE tinggi (${high}) harus lebih kecil dari DTE dini (${early}).`);
        if (hint) {
            hint.hidden = issues.length === 0;
            hint.textContent = issues.join(' ');
            hint.className = 'live-hint is-error';
        }
        parameterForm.elements.minimum_available?.setCustomValidity(minAvail > period ? 'H minimum tidak boleh melebihi Periode.' : '');
        parameterForm.elements.dte_critical?.setCustomValidity(crit >= high ? 'DTE kritis harus lebih kecil dari DTE tinggi.' : '');
        parameterForm.elements.dte_high?.setCustomValidity(high >= early ? 'DTE tinggi harus lebih kecil dari DTE dini.' : '');
    };
    parameterForm.addEventListener('input', syncParameters);
    syncParameters();
}

// 13. Konfirmasi Aksi Destruktif (Pembatalan Draft, Pembatalan PO, Pembalikan Transaksi)
document.addEventListener('click', event => {
    const btn = event.target.closest('[data-confirm]');
    if (!btn) return;
    if (!window.confirm(btn.dataset.confirm)) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }
});

// 14. Tombol Cetak Halaman Laporan
document.querySelectorAll('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));

// 15. Dropdown Ringkasan Peringatan pada Lonceng Topbar (Klik Buka/Tutup, Klik Luar, & Tombol Escape)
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
