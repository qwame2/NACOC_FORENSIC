/**
 * Enhances Weapon / Firearm "Loaded Status" and "Condition at Recovery"
 * dropdowns with Select2 + tagging (allows typing & submitting custom entries).
 */

const WEAPON_SELECT_SELECTOR = [
    'select#wpnLoadedStatus',
    'select#wpnCondition',
    'select[name*="[weapon_loaded_status]"]',
    'select[name*="[weapon_condition_at_recovery]"]',
].join(', ');

function getPlaceholderForSelect(el) {
    const id = el.id || '';
    const name = el.getAttribute('name') || '';
    if (id === 'wpnLoadedStatus' || name.includes('weapon_loaded_status')) {
        return 'Select or type loaded status...';
    }
    return 'Select or type condition...';
}

function commitCustomValue($, el, rawTerm) {
    const term = String(rawTerm || '').trim();
    if (!term) return false;

    const existing = Array.from(el.options).find(
        (opt) => opt.value.toLowerCase() === term.toLowerCase() || opt.text.toLowerCase() === term.toLowerCase()
    );

    const valueToSelect = existing ? existing.value : term;
    if (!existing) {
        const opt = new Option(term, term, true, true);
        el.add(opt);
    }

    $(el).val(valueToSelect).trigger('change');
    if ($(el).data('select2')) {
        $(el).select2('close');
    }
    return true;
}

function enhanceWeaponSelect(el) {
    const $ = window.jQuery;
    if (!$ || !$.fn || !$.fn.select2) return;
    if (!el || el.tagName !== 'SELECT') return;

    const $el = $(el);
    if ($el.data('select2')) return;

    const placeholder = getPlaceholderForSelect(el);

    $el.select2({
        tags: true,
        allowClear: true,
        width: '100%',
        placeholder,
        createTag(params) {
            const term = String(params?.term || '').trim();
            if (!term) return null;
            return {
                id: term,
                text: term,
                newTag: true,
            };
        },
        insertTag(data, tag) {
            data.unshift(tag);
        },
    });

    $el.on('select2:open', () => {
        setTimeout(() => {
            const searchField = document.querySelector('.select2-container--open .select2-search__field');
            if (!searchField || searchField.dataset.weaponEnterBound === '1') return;
            searchField.dataset.weaponEnterBound = '1';

            searchField.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter' && e.which !== 13) return;

                const term = String(searchField.value || '').trim();
                if (!term) return;

                e.preventDefault();
                e.stopImmediatePropagation();
                commitCustomValue($, el, term);
            }, true);
        }, 0);
    });
}

function initAllWeaponSelect2(root = document) {
    if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) return;
    if (!root || typeof root.querySelectorAll !== 'function') return;

    if (root instanceof Element && root.matches(WEAPON_SELECT_SELECTOR)) {
        enhanceWeaponSelect(root);
    }

    root.querySelectorAll(WEAPON_SELECT_SELECTOR).forEach((el) => {
        enhanceWeaponSelect(el);
    });
}

function startWeaponSelect2Observer() {
    if (typeof document === 'undefined' || window.__weaponSelect2Initialized) return;
    window.__weaponSelect2Initialized = true;

    const boot = () => {
        initAllWeaponSelect2(document);

        if (typeof MutationObserver === 'function' && document.body) {
            const observer = new MutationObserver((mutations) => {
                for (const mutation of mutations) {
                    for (const node of mutation.addedNodes) {
                        if (node.nodeType === 1) {
                            initAllWeaponSelect2(node);
                        }
                    }
                }
            });
            observer.observe(document.body, { childList: true, subtree: true });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
}

startWeaponSelect2Observer();
