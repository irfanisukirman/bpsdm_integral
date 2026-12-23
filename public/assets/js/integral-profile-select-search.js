(() => {
    const form = document.getElementById('formAccountSettings') || document.getElementById('reusableForm');
    const $ = window.jQuery;
    if (!form || !$?.fn.select2) return;

    const enhanced = new Set();
    let queued = false;

    function eligible(select) {
        return !select.multiple && !select.matches(':disabled') &&
            [...select.options].filter(option => option.value !== '' && !option.disabled && !option.parentElement.disabled).length > 5;
    }

    function sync() {
        queued = false;
        for (const select of enhanced) {
            if (!form.contains(select) || !eligible(select)) {
                $(select).off('.profileSearch').select2('destroy');
                enhanced.delete(select);
            }
        }

        for (const select of form.querySelectorAll('select')) {
            if (!eligible(select)) continue;
            const element = $(select);
            if (enhanced.has(select)) {
                element.trigger('change.select2');
                continue;
            }

            const focused = document.activeElement === select;
            const placeholder = [...select.options].find(option => option.value === '')?.textContent;
            element.select2({
                theme: 'bootstrap-5',
                width: '100%',
                placeholder,
                minimumResultsForSearch: 6,
                language: {
                    noResults: () => 'Data tidak ditemukan',
                    searching: () => 'Mencari...'
                }
            });

            // Select2 emits a jQuery change event. Unit selectors listen for native changes.
            if (select.name === 'institution_id' || select.closest('[data-institution-unit-picker]')) {
                element.on('select2:select.profileSearch select2:clear.profileSearch', () => {
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                });
            }
            enhanced.add(select);
            if (focused) element.next('.select2-container').find('.select2-selection').trigger('focus');
        }
    }

    function schedule() {
        if (queued) return;
        queued = true;
        queueMicrotask(sync);
    }

    const containsSelect = node => node instanceof Element &&
        (node.matches('select, option, optgroup') || !!node.querySelector('select'));

    const observer = new MutationObserver(records => {
        if (records.some(record => {
            if (record.target instanceof Element && record.target.matches('select, option, optgroup, fieldset')) return true;
            return [...record.addedNodes, ...record.removedNodes].some(containsSelect);
        })) schedule();
    });

    observer.observe(form, { subtree: true, childList: true, attributes: true, attributeFilter: ['disabled'] });
    $(document).on('select2:open.profileSearch', () => {
        const search = document.querySelector('.select2-container--open .select2-search__field');
        if (search) {
            search.placeholder = 'Cari pilihan...';
            search.setAttribute('aria-label', 'Cari pilihan');
            search.focus();
        }
    });

    sync();
})();
