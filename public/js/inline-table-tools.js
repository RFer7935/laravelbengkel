/**
 * TableRowTools — reusable copy + inline-edit helpers for master-data style
 * tables (plain HTML tables rendered from JS, no framework).
 *
 * Copy:
 *   TableRowTools.copyText(str)                       -> single value to clipboard
 *   TableRowTools.copyRowsTSV(headers, rows)           -> TSV (paste into Excel/Sheets)
 *   TableRowTools.copyTableAsTSV(tableEl)              -> reads a live, already-rendered
 *     <table> DOM (thead th labels + tbody td content) and copies it as TSV. Works no matter
 *     how the table was built (string-concat innerHTML, DOM API, etc) since it only reads
 *     the resulting DOM at click time -- use this for read-only/report tables where wiring
 *     per-cell copy or an inline editor isn't worth it. A cell containing a live
 *     <input>/<select>/<textarea> (e.g. a physical-count field being typed in) copies that
 *     control's current value/selected label instead of its (often blank) textContent —
 *     checkboxes/radios copy as 'ya'/'tidak'.
 *
 * Inline row edit:
 *   const editor = TableRowTools.createRowEditor({
 *     fields: [
 *       { key: 'name', label: 'Nama', type: 'text' },
 *       { key: 'price_tier_2', label: 'Harga HET', type: 'number' },
 *       { key: 'business_type', label: 'Jenis', type: 'select', options: [{value:'retail', label:'Retail'}, ...] },
 *     ],
 *     getCellEl(tr, key)   -> the <td> (or element inside it) to swap into an input/select
 *     getValue(record, key) -> current display value
 *     onSave(record, changedFields) -> Promise, must reject with { fields: {key: msg} } on validation error.
 *       changedFields only contains the fields listed above (with their new values) —
 *       if the backend's update validation requires ALL fields (not "sometimes"), merge
 *       the rest from `record` yourself inside onSave before sending the request.
 *     onSaved(tr, savedRecord)  -> optional, called after a successful save
 *     onError(err)              -> optional, called for non-field errors (network, etc.)
 *     getActionsEl(tr)          -> optional, <td>/element whose content is swapped for Save/Cancel buttons
 *   });
 *   editor.enterEditMode(tr, record);
 *
 * Field types: 'text' (default), 'number', 'select' (needs field.options).
 */
(function () {
    function copyText(str) {
        const value = str == null ? '' : String(str);
        if (navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(value);
        }
        // Fallback for browsers/contexts without the async clipboard API.
        const ta = document.createElement('textarea');
        ta.value = value;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try {
            document.execCommand('copy');
        } finally {
            document.body.removeChild(ta);
        }
        return Promise.resolve();
    }

    function tsvEscape(v) {
        const s = v == null ? '' : String(v);
        return s.replace(/\t/g, ' ').replace(/\r?\n/g, ' ');
    }

    function copyRowsTSV(headers, rows) {
        const lines = [];
        if (headers && headers.length) lines.push(headers.map(tsvEscape).join('\t'));
        rows.forEach((row) => lines.push(row.map(tsvEscape).join('\t')));
        return copyText(lines.join('\n'));
    }

    function cellTextForCopy(td) {
        // Prefer a live form control's current value over static text, so tables with
        // editable cells (e.g. a physical-count <input>) copy what the user actually
        // entered, not blank/stale markup. Multiple controls in one cell: join with ' '.
        const controls = td.querySelectorAll('input, select, textarea');
        if (!controls.length) return td.textContent.trim();
        const parts = Array.from(controls).map((el) => {
            const tag = el.tagName.toLowerCase();
            if (tag === 'select') {
                const opt = el.options[el.selectedIndex];
                return opt ? opt.textContent.trim() : '';
            }
            if (tag === 'input' && (el.type === 'checkbox' || el.type === 'radio')) {
                return el.checked ? 'ya' : 'tidak';
            }
            return (el.value || '').trim();
        });
        return parts.join(' ').trim();
    }

    function copyTableAsTSV(table) {
        if (!table) return Promise.resolve();
        const headers = Array.from(table.querySelectorAll('thead th')).map((th) => th.textContent.trim());
        const rows = Array.from(table.querySelectorAll('tbody tr'))
            .map((tr) => Array.from(tr.querySelectorAll('td')).map(cellTextForCopy))
            .filter((row) => row.length > 0);
        return copyRowsTSV(headers, rows);
    }

    /**
     * Adds a small "click to copy" affordance to a table cell. Copies the
     * cell's current text content (or a custom getter's return value).
     */
    function makeCellCopyable(td, opts) {
        opts = opts || {};
        td.classList.add('group', 'relative', 'cursor-copy');
        td.title = opts.title || 'Klik untuk menyalin';
        td.addEventListener('click', function (e) {
            if (e.target.closest('button, a, input, select, textarea')) return;
            const value = opts.getValue ? opts.getValue() : td.textContent.trim();
            copyText(value).then(function () {
                if (opts.onCopied) opts.onCopied(value);
            });
        });
    }

    function createRowEditor(config) {
        function buildInput(field, currentValue) {
            if (field.type === 'select') {
                const select = document.createElement('select');
                select.className =
                    'w-full px-2 py-1 bg-white border border-emerald-300 rounded-lg text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600';
                select.dataset.field = field.key;
                (field.options || []).forEach(function (opt) {
                    const o = document.createElement('option');
                    o.value = opt.value;
                    o.textContent = opt.label;
                    if (String(opt.value) === String(currentValue)) o.selected = true;
                    select.appendChild(o);
                });
                return select;
            }
            const input = document.createElement('input');
            input.type = field.type === 'number' ? 'number' : 'text';
            if (field.type === 'number') input.step = field.step || 'any';
            input.value = currentValue == null ? '' : currentValue;
            input.className =
                'w-full px-2 py-1 bg-white border border-emerald-300 rounded-lg text-xs font-semibold text-slate-800 focus:outline-none focus:border-emerald-600';
            input.dataset.field = field.key;
            return input;
        }

        function clearFieldError(tr, key) {
            const el = tr.querySelector('[data-field-error="' + key + '"]');
            if (el) el.remove();
        }

        function showFieldError(cellEl, tr, key, message) {
            clearFieldError(tr, key);
            const err = document.createElement('div');
            err.dataset.fieldError = key;
            err.className = 'text-[10px] text-rose-600 font-semibold mt-0.5';
            err.textContent = message;
            cellEl.appendChild(err);
        }

        function enterEditMode(tr, record) {
            if (tr.__editing) return;
            tr.__editing = true;
            tr.classList.add('bg-amber-50/60');

            const inputs = {};
            config.fields.forEach(function (field) {
                const cellEl = config.getCellEl(tr, field.key);
                if (!cellEl) return;
                const currentValue = config.getValue(record, field.key);
                cellEl.dataset.originalHtml = cellEl.innerHTML;
                cellEl.innerHTML = '';
                const input = buildInput(field, currentValue);
                cellEl.appendChild(input);
                inputs[field.key] = input;
            });

            const actionsEl = config.getActionsEl ? config.getActionsEl(tr) : null;
            let originalActionsHtml = null;
            if (actionsEl) {
                originalActionsHtml = actionsEl.innerHTML;
                actionsEl.innerHTML = '';

                const saveBtn = document.createElement('button');
                saveBtn.type = 'button';
                saveBtn.textContent = 'Simpan';
                saveBtn.className = 'text-emerald-700 hover:text-emerald-900 font-bold hover:underline cursor-pointer';

                const cancelBtn = document.createElement('button');
                cancelBtn.type = 'button';
                cancelBtn.textContent = 'Batal';
                cancelBtn.className = 'text-slate-500 hover:text-slate-700 font-medium hover:underline cursor-pointer';

                actionsEl.appendChild(saveBtn);
                actionsEl.appendChild(cancelBtn);

                cancelBtn.addEventListener('click', function () {
                    exitEditMode(tr, false);
                });

                saveBtn.addEventListener('click', function () {
                    submit();
                });
            }

            function exitEditMode(rowEl, keepValues) {
                rowEl.__editing = false;
                rowEl.classList.remove('bg-amber-50/60');
                config.fields.forEach(function (field) {
                    const cellEl = config.getCellEl(rowEl, field.key);
                    if (!cellEl) return;
                    clearFieldError(rowEl, field.key);
                    if (!keepValues && cellEl.dataset.originalHtml != null) {
                        cellEl.innerHTML = cellEl.dataset.originalHtml;
                    }
                    delete cellEl.dataset.originalHtml;
                });
                if (actionsEl && originalActionsHtml != null) {
                    actionsEl.innerHTML = originalActionsHtml;
                }
            }

            async function submit() {
                const changed = {};
                config.fields.forEach(function (field) {
                    const raw = inputs[field.key].value;
                    changed[field.key] = field.type === 'number' ? (raw === '' ? null : Number(raw)) : raw;
                });

                config.fields.forEach(function (field) {
                    clearFieldError(tr, field.key);
                });

                if (actionsEl) actionsEl.style.opacity = '0.5';
                try {
                    const saved = await config.onSave(record, changed);
                    exitEditMode(tr, false);
                    if (config.onSaved) config.onSaved(tr, saved || record);
                } catch (err) {
                    if (actionsEl) actionsEl.style.opacity = '1';
                    const fieldErrors = (err && err.fields) || {};
                    let hasFieldError = false;
                    Object.keys(fieldErrors).forEach(function (key) {
                        const cellEl = config.getCellEl(tr, key);
                        if (cellEl) {
                            hasFieldError = true;
                            showFieldError(cellEl, tr, key, fieldErrors[key]);
                        }
                    });
                    if (!hasFieldError && config.onError) {
                        config.onError(err);
                    }
                }
            }
        }

        return { enterEditMode: enterEditMode };
    }

    window.TableRowTools = {
        copyText: copyText,
        copyRowsTSV: copyRowsTSV,
        copyTableAsTSV: copyTableAsTSV,
        makeCellCopyable: makeCellCopyable,
        createRowEditor: createRowEditor,
    };
})();
