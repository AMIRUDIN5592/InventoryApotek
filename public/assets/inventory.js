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

document.querySelectorAll('[data-password]').forEach(button => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.password);
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.setAttribute('aria-label', visible ? 'Sembunyikan kata sandi' : 'Lihat kata sandi');
    });
});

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
    root.querySelectorAll('select:not([data-no-select2])').forEach(select => {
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

        $select.on('select2:select select2:unselect select2:clear', () => {
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
}

if (window.jQuery) {
    window.jQuery(document).on('select2:open', () => {
        const searchField = document.querySelector('.select2-container--open .select2-search__field');
        searchField?.focus();
    });
}

initSelect2(document);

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
document.querySelectorAll('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));
