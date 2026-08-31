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
 * Click-to-edit a single cell (spreadsheet-style — the only inline-edit pattern in
 * this file; every table using it should use this, not a per-row "Edit" button):
 *   TableRowTools.makeCellEditable(td, {
 *     type: 'text' | 'number' | 'select',   // default 'text'
 *     options: [{value, label}],             // for type 'select'
 *     getValue: () => currentRawValue,
 *     onSave: (newValue) => Promise,          // called only when value actually changed;
 *                                              // reject with {message} or Error to show
 *                                              // an inline error and revert
 *     onSaved: (newValue, result) => {},
 *     formatDisplay: (newValue, result) => htmlString,   // OPTIONAL. When given, its
 *       return value is inserted as HTML (trusted, caller-controlled -- e.g. to redraw a
 *       colored badge <span> after a select changes) instead of escaped text. Omit it for
 *       plain-text fields; the raw newValue is then inserted safely via textContent.
 *   });
 *   Click enters edit mode; Enter/blur saves; Esc cancels; Tab saves and moves to the
 *   next editable cell in the row (Shift+Tab moves back). Do NOT also wire the same td
 *   with makeCellCopyable — click means edit here; use the row/table copy buttons for
 *   copying instead.
 *
 * (There used to be a createRowEditor() here — a per-row "Edit Cepat" button that swapped
 * the whole row into inputs. It's been removed now that every table has migrated to
 * makeCellEditable; don't reintroduce a per-row-button pattern.)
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

    let stylesInjected = false;
    function injectClickEditStyles() {
        if (stylesInjected || document.getElementById('trt-click-edit-styles')) return;
        stylesInjected = true;
        const style = document.createElement('style');
        style.id = 'trt-click-edit-styles';
        style.textContent = [
            '.trt-cell-editable{cursor:text;}',
            '.trt-cell-editable:hover{background-color:rgba(16,185,129,0.08);box-shadow:inset 0 0 0 1px rgba(16,185,129,0.35);}',
            '.trt-cell-editing{background-color:#fff;box-shadow:inset 0 0 0 1px #10b981;padding:2px !important;}',
            '.trt-cell-input{width:100%;border:0;outline:0;padding:2px 4px;font:inherit;color:inherit;background:transparent;}',
            '.trt-cell-saving{opacity:.55;pointer-events:none;}',
            '.trt-cell-error{color:#e11d48;font-size:10px;font-weight:600;margin-top:2px;white-space:normal;}',
        ].join('');
        document.head.appendChild(style);
    }

    /**
     * Click-to-edit a single table cell, spreadsheet-style: click the cell to turn it
     * into an in-place input/select, Enter/blur saves, Esc cancels, Tab saves and moves
     * to the next editable cell in the same row (Shift+Tab moves back).
     *
     * makeCellEditable(td, opts):
     *   type          -> 'text' (default) | 'number' | 'select' (needs opts.options)
     *   options       -> [{value, label}] for type 'select'
     *   step          -> input[type=number] step, default 'any'
     *   getValue()    -> raw current value, used to populate the input/select
     *   onSave(newValue) -> Promise. Resolve with the saved record/value, or reject with
     *     { message } (or a plain Error) to show an inline error and revert the cell.
     *     Called ONLY when the value actually changed. If the backend needs the full
     *     record (not just this field), build that full payload inside onSave -- the
     *     helper always triggers one request per cell, not per row.
     *   onSaved(newValue, result) -> optional, called after a successful save
     *   formatDisplay(newValue, result) -> optional, returns the text to show in the cell
     *     after saving (default: String(newValue))
     *   onError(err)  -> optional, called in addition to showing the inline error
     *
     * Cells that should NOT be editable must simply never call this function -- leave
     * them as plain <td> so they don't look or behave like editable cells.
     *
     * NOTE on copy: a cell wired with makeCellEditable should NOT also be wired with
     * makeCellCopyable -- click means "edit" here, not "copy". Use the row/table-level
     * "Salin Baris Terpilih" / "Salin Tabel" copy buttons for copying instead.
     */
    function makeCellEditable(td, opts) {
        opts = opts || {};
        injectClickEditStyles();
        td.classList.add('trt-cell-editable');
        td.addEventListener('click', function (e) {
            if (e.target.closest('button, a, input, select, textarea')) return;
            enterCellEditMode(td, opts);
        });
    }

    function clearCellError(td) {
        const tr = td.closest('tr');
        const err = tr && tr.querySelector('[data-cell-error-for]');
        if (err && err.dataset.cellErrorFor === String(td.dataset.trtCellId)) err.remove();
    }

    let cellIdSeq = 0;

    function showCellError(td, message) {
        clearCellError(td);
        if (!td.dataset.trtCellId) td.dataset.trtCellId = String(++cellIdSeq);
        const err = document.createElement('div');
        err.className = 'trt-cell-error';
        err.dataset.cellErrorFor = td.dataset.trtCellId;
        err.textContent = message;
        td.appendChild(err);
    }

    function findAdjacentEditableCell(td, direction) {
        const tr = td.closest('tr');
        if (!tr) return null;
        const cells = Array.from(tr.querySelectorAll('td.trt-cell-editable'));
        const idx = cells.indexOf(td);
        if (idx === -1) return null;
        return cells[idx + direction] || null;
    }

    function enterCellEditMode(td, opts) {
        if (td.__editing) return;
        td.__editing = true;
        clearCellError(td);
        td.classList.add('trt-cell-editing');
        const originalHtml = td.innerHTML;
        const currentValue = opts.getValue ? opts.getValue() : td.textContent.trim();

        let input;
        if (opts.type === 'select') {
            input = document.createElement('select');
            (opts.options || []).forEach(function (o) {
                const el = document.createElement('option');
                el.value = o.value;
                el.textContent = o.label;
                if (String(o.value) === String(currentValue)) el.selected = true;
                input.appendChild(el);
            });
        } else {
            input = document.createElement('input');
            input.type = opts.type === 'number' ? 'number' : 'text';
            if (opts.type === 'number') input.step = opts.step || 'any';
            input.value = currentValue == null ? '' : currentValue;
        }
        input.className = 'trt-cell-input';
        td.innerHTML = '';
        td.appendChild(input);
        input.focus();
        if (input.select) input.select();

        let settled = false;

        function restore() {
            td.__editing = false;
            td.classList.remove('trt-cell-editing', 'trt-cell-saving');
            td.innerHTML = originalHtml;
        }

        function commit(moveDir) {
            const newValue = input.value;
            const unchanged = String(newValue) === String(currentValue == null ? '' : currentValue);
            if (unchanged) {
                restore();
                if (moveDir) focusAdjacent(td, moveDir);
                return;
            }
            td.classList.add('trt-cell-saving');
            input.disabled = true;
            Promise.resolve(opts.onSave ? opts.onSave(newValue) : null)
                .then(function (result) {
                    td.__editing = false;
                    td.classList.remove('trt-cell-editing', 'trt-cell-saving');
                    if (opts.formatDisplay) {
                        // Caller-controlled HTML (e.g. to redraw a styled badge) -- trusted,
                        // same as how the page already builds its own row markup.
                        td.innerHTML = opts.formatDisplay(newValue, result);
                    } else {
                        td.innerHTML = '';
                        td.textContent = String(newValue);
                    }
                    if (opts.onSaved) opts.onSaved(newValue, result);
                    if (moveDir) focusAdjacent(td, moveDir);
                })
                .catch(function (err) {
                    restore();
                    const message = (err && err.message) || 'Gagal menyimpan.';
                    showCellError(td, message);
                    if (opts.onError) opts.onError(err);
                });
        }

        function finish(save, moveDir) {
            if (settled) return;
            settled = true;
            if (save) {
                commit(moveDir);
            } else {
                restore();
            }
        }

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                finish(true, 0);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                finish(false);
            } else if (e.key === 'Tab') {
                e.preventDefault();
                finish(true, e.shiftKey ? -1 : 1);
            }
        });
        input.addEventListener('blur', function () {
            setTimeout(function () {
                finish(true, 0);
            }, 0);
        });
        if (input.tagName === 'SELECT') {
            input.addEventListener('change', function () {
                finish(true, 0);
            });
        }
    }

    function focusAdjacent(td, direction) {
        const next = findAdjacentEditableCell(td, direction);
        if (next) next.click();
    }

    window.TableRowTools = {
        copyText: copyText,
        copyRowsTSV: copyRowsTSV,
        copyTableAsTSV: copyTableAsTSV,
        makeCellCopyable: makeCellCopyable,
        makeCellEditable: makeCellEditable,
    };
})();
