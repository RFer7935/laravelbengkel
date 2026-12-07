/**
 * K106 - <input type="date"> tampil dd/mm/yyyy di semua layar (flatpickr).
 * Nilai input (.value, event change/input, kiriman form/API) TETAP Y-m-d; hanya tampilannya yang berubah.
 * Input yang muncul belakangan (modal, SweetAlert, tabel inline) diambil MutationObserver.
 * <input type="month"> dibiarkan native.
 */
import flatpickr from 'flatpickr';
import { Indonesian } from 'flatpickr/dist/esm/l10n/id.js';
import 'flatpickr/dist/flatpickr.min.css';

const valueDesc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
const SEL = 'input[type="date"]:not([data-native-date])';

function sameDate(fp, v) {
    return fp.selectedDates.length
        ? fp.formatDate(fp.selectedDates[0], 'Y-m-d') === v
        : v === '';
}

export function enhance(el) {
    if (!el || el.__fp || el.type !== 'date' || el.hasAttribute('data-native-date')) return;
    const fp = flatpickr(el, {
        altInput: true,
        altFormat: 'd/m/Y',
        dateFormat: 'Y-m-d',
        allowInput: true,
        disableMobile: true,
        locale: Indonesian,
        minDate: el.min || undefined,
        maxDate: el.max || undefined,
        altInputClass: el.className,
    });
    if (!fp || Array.isArray(fp)) return;
    el.__fp = fp;
    const alt = fp.altInput;
    alt.placeholder = el.placeholder || 'dd/mm/yyyy';
    alt.autocomplete = 'off';
    ['title', 'aria-label'].forEach((a) => el.hasAttribute(a) && alt.setAttribute(a, el.getAttribute(a)));
    if (el.id && !el.getAttribute('aria-label')) {
        const lbl = document.querySelector('label[for="' + CSS.escape(el.id) + '"]');
        if (lbl) alt.setAttribute('aria-label', lbl.textContent.trim());
    }

    // el.value = '2026-12-07' dari kode lama harus ikut mengubah tampilan.
    let busy = false;
    Object.defineProperty(el, 'value', {
        configurable: true,
        get() { return valueDesc.get.call(this); },
        set(v) {
            valueDesc.set.call(this, v);
            if (busy) return;
            const s = valueDesc.get.call(this);
            if (sameDate(fp, s)) return;
            busy = true;
            try { s === '' ? fp.clear(false) : fp.setDate(s, false, 'Y-m-d'); } finally { busy = false; }
        },
    });
    el.focus = () => alt.focus();
    el.blur = () => alt.blur();

    // disabled/min/max/required yang diubah belakangan.
    new MutationObserver(() => {
        alt.disabled = el.disabled;
        alt.required = el.required;
        const mn = el.min ? fp.parseDate(el.min, 'Y-m-d') : undefined;
        const mx = el.max ? fp.parseDate(el.max, 'Y-m-d') : undefined;
        if (String(mn) !== String(fp.config.minDate)) fp.set('minDate', mn);
        if (String(mx) !== String(fp.config.maxDate)) fp.set('maxDate', mx);
    }).observe(el, { attributes: true, attributeFilter: ['disabled', 'required', 'min', 'max'] });
}

function scan(root) {
    if (root.nodeType !== 1) return;
    if (root.matches(SEL)) enhance(root);
    root.querySelectorAll && root.querySelectorAll(SEL).forEach(enhance);
}

window.DateInput = { enhance };
scan(document.documentElement);
new MutationObserver((muts) => muts.forEach((m) => m.addedNodes.forEach(scan)))
    .observe(document.documentElement, { childList: true, subtree: true });
