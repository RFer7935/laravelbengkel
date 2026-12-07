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
 *     type: 'text' | 'number' | 'select' | 'date',   // default 'text'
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
 *   next editable cell in the row (Shift+Tab moves back). Enter while editing saves and
 *   moves down to the cell below in same column; Shift+Enter moves up. Arrow keys
 *   move focus between editable cells without entering edit mode (skipping readonly cells).
 *
 * (There used to be a createRowEditor() here — a per-row "Edit Cepat" button that swapped
 * the whole row into inputs. It's been removed now that every table has migrated to
 * makeCellEditable; don't reintroduce a per-row-button pattern.)
 *
 * Excel-like keyboard navigation (when an editable cell is focused):
 *   ArrowUp/Down/Left/Right - move focus to adjacent editable cell (skips readonly)
 *   Enter (while editing) - save and move down to cell below in same column
 *   Shift+Enter (while editing) - save and move up
 *   Tab - save and move right (Shift+Tab moves left) - unchanged
 *   Ctrl+D - fill down: copy value from current/selected cell to cells below
 *   Ctrl+C - copy selected range as TSV
 *   paste (with cell focused) - paste TSV starting from focused cell
 *
 * ============================================================================
 * GLOBAL DECLARATIVE MECHANISM (use this — pages should not write JS wiring)
 * ============================================================================
 * makeCellEditable/enterCellEditMode above are the low-level primitives this is built on;
 * pages should NOT call them directly anymore. Mark a table with data attributes once and
 * this file wires ALL of it — including rows a page renders later via
 * `tbody.innerHTML = ...` — via ONE delegated click listener on the <table> itself (never
 * replaced, unlike its tbody), which is what survives re-renders without the page calling
 * any init function again. This is why earlier per-page wiring kept getting missed on new
 * tables and lost on re-render — delegation at a stable element fixes both.
 *
 *   <table data-editable
 *          data-resource="/api/products"     REQUIRED. Saves PUT to `${resource}/${id}`.
 *          data-full-record>                 OPTIONAL, see below. No value needed.
 *     <thead>
 *       <tr>
 *         <th data-field="name" data-type="text">Nama</th>
 *         <th data-field="category_id" data-type="select" data-options="categories">Kategori</th>
 *         <th data-readonly>Stok</th>                  <!-- explicitly marked non-editable -->
 *       </tr>
 *     </thead>
 *     <tbody>
 *       <tr data-id="123">                             <!-- REQUIRED on every editable row -->
 *         <td data-field="name">Produk A</td>
 *         <td data-field="category_id" data-value="5">Sparepart</td>
 *         <td>50</td>                                  <!-- readonly cell: no data-field -->
 *       </tr>
 *     </tbody>
 *   </table>
 *
 * - Every <th> in an editable table's thead must carry EITHER data-field OR data-readonly.
 *   Neither = forgotten, and tools/verify-editable-tables.js will flag it.
 * - data-type on the <th> (not repeated per cell): 'text' (default) | 'number' | 'select' | 'date'.
 *   'select' requires data-options.
 * - data-options="name" on a select <th>: looks up options registered via
 *   TableRowTools.setOptions(name, [{value, label}, ...]) at render time -- register the
 *   list (after fetching it) before/whenever the data is ready; edits opened after that
 *   point see the current list.
 * - A <td data-field="x">'s textContent is the current value BY DEFAULT. Set data-value on
 *   the <td> instead whenever displayed text isn't the raw value:
 *     - select columns: RAW value in data-value (e.g. data-value="5"), human label as the
 *       visible text (e.g. "Sparepart").
 *     - a text/number field showing a placeholder for null/empty (e.g. "-"): data-value=""
 *       so an edit (or a data-full-record save of a DIFFERENT field in the same row) doesn't
 *       send the placeholder text as if it were real data.
 *   data-value always wins over textContent when present.
 * - data-full-record (table-level): set this when the endpoint requires the WHOLE record on
 *   every PUT (no "sometimes"/partial support, e.g. an update() that requires several
 *   fields together). When set, a save reads every data-field cell in that row (data-value
 *   if present else textContent) and PUTs the merged object instead of just the one changed
 *   field -- still ONE request per cell click, just a fuller body.
 * - After a successful save: text/number cells show the raw new value (escaped). select
 *   cells show the matching option's label from the registered list. This generic layer
 *   does NOT reproduce custom colored-badge HTML a page might have shown before -- that's a
 *   deliberate simplification (one generic renderer beats N per-page formatDisplay
 *   callbacks); pages that need a badge back can restyle via CSS keyed off data-value, or a
 *   future data-badge-source hook if that turns out to be worth the complexity.
 * - Server-side status/role guards (e.g. "only while pending", "only super_admin") are NOT
 *   this layer's job -- it just PUTs and shows whatever error the server returns. Enforce
 *   those in the controller; the UI here stays generic and simply surfaces the message.
 * - Listen for `table.addEventListener('trt:saved', e => { e.detail.td, .tr, .field, .value,
 *   .record, .recordId })` if a page needs to react to a save (e.g. refresh a derived
 *   summary card) -- still zero per-cell wiring, one listener per table at most.
 * - Auto-init runs once on DOMContentLoaded (or immediately if the DOM is already parsed)
 *   and scans the whole document for table[data-editable]. A table inserted into the page
 *   AFTER that point (not just new rows inside an existing table -- that's automatic) needs
 *   TableRowTools.initEditableTable(tableEl) called on it once.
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
            '.trt-cell-editable,table[data-editable] td[data-field]{cursor:text;}',
            '.trt-cell-editable:hover,table[data-editable] td[data-field]:hover{background-color:rgba(16,185,129,0.08);box-shadow:inset 0 0 0 1px rgba(16,185,129,0.35);}',
            '.trt-cell-editing{background-color:#fff;box-shadow:inset 0 0 0 1px #10b981;padding:2px !important;}',
            '.trt-cell-input{width:100%;border:0;outline:0;padding:2px 4px;font:inherit;color:inherit;background:transparent;}',
            '.trt-cell-saving{opacity:.55;pointer-events:none;}',
            '.trt-cell-error{color:#e11d48;font-size:10px;font-weight:600;margin-top:2px;white-space:normal;}',
            '.trt-cell-selected{background-color:rgba(79,70,229,0.25)!important;}',
            '.trt-cell-focus-ring{outline:2px solid #10b981;outline-offset:-2px;}',
        ].join('');
        document.head.appendChild(style);
    }

    /**
     * Click-to-edit a single table cell, spreadsheet-style: click the cell to turn it
     * into an in-place input/select, Enter/blur saves, Esc cancels, Tab saves and moves
     * to the next editable cell in the same row (Shift+Tab moves back).
     *
     * makeCellEditable(td, opts):
     *   type          -> 'text' (default) | 'number' | 'select' | 'date'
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
        td.tabIndex = -1; // Allow programmatic focus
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
        // data-field is the one thing both makeCellEditable(td, ...) callers and the
        // declarative table[data-editable] mechanism always set on an editable cell.
        const cells = Array.from(tr.querySelectorAll('td[data-field]'));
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
        // For 'date' type, the displayed text may be a human-readable format
        // (e.g. '5 Sep 2026') while data-value holds the raw ISO YYYY-MM-DD.
        // Always read the raw value from data-value so the date input gets
        // a parseable value instead of the formatted text.
        const currentValue = opts.getValue
            ? opts.getValue()
            : (opts.type === 'date' && td.dataset.value != null
                ? td.dataset.value
                : td.textContent.trim());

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
            input.type = opts.type === 'number' ? 'number' : (opts.type === 'date' ? 'date' : 'text');
            if (opts.type === 'number') input.step = opts.step || 'any';
            // opts.money (th data-money): tampil titik ribuan lewat form-ux.js; input.value tetap angka polos.
            if (opts.type === 'number' && opts.money) input.setAttribute('data-rupiah', '');
            input.value = currentValue == null ? '' : currentValue;
        }
        input.className = 'trt-cell-input';
        td.innerHTML = '';
        td.appendChild(input);
        if (window.FormUX) FormUX.init(input);
        // K106: input tanggal tampil dd/mm/yyyy (flatpickr). Dipasang sekarang (bukan lewat observer) supaya fokus/blur-nya benar.
        if (opts.type === 'date' && window.DateInput) DateInput.enhance(input);
        const fp = input.__fp || null;
        const ctl = fp ? fp.altInput : input; // elemen yang benar-benar diketik/difokus
        ctl.focus();
        if (ctl.select) ctl.select();

        let settled = false;

        function restore() {
            td.__editing = false;
            td.classList.remove('trt-cell-editing', 'trt-cell-saving');
            td.innerHTML = originalHtml;
            td.tabIndex = -1;
            td.focus();
        }

        function commit(moveDir) {
            const newValue = input.value;
            const unchanged = opts.money && opts.type === 'number' && newValue !== ''
                ? Number(newValue) === Math.round(Number(currentValue))
                : String(newValue) === String(currentValue == null ? '' : currentValue);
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
                    // Keep data-value in sync so cellCurrentValue() reads fresh values
                    // (critical for fill-down/paste/select and data-full-record payloads).
                    if (td.dataset.value != null) td.dataset.value = String(newValue);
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

        ctl.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                // Enter: save and move down (Shift+Enter moves up)
                if (e.shiftKey) finish(true, -2); // -2 = up
                else finish(true, 2); // 2 = down
            } else if (e.key === 'Escape') {
                e.preventDefault();
                finish(false);
            } else if (e.key === 'Tab') {
                e.preventDefault();
                finish(true, e.shiftKey ? -1 : 1);
            }
        });
        ctl.addEventListener('blur', function () {
            setTimeout(function () {
                if (fp && fp.isOpen) return; // sedang memilih di kalender; onClose/change yang menyimpan
                finish(true, 0);
            }, 0);
        });
        // Pilih tanggal di kalender menutupnya -> simpan. Enter/Esc/Tab sudah ditangani keydown (yang jalan lebih dulu).
        if (fp) fp.config.onClose.push(function () { setTimeout(function () { finish(true, 0); }, 0); });
        if (input.tagName === 'SELECT') {
            input.addEventListener('change', function () {
                finish(true, 0);
            });
        }
    }

    function focusAdjacent(td, direction) {
        let next, enterEditMode;
        if (direction === 2) {
            next = findEditableCellInColumn(td, 1);
            enterEditMode = false; // Enter: move down, focus only (Excel-like)
        } else if (direction === -2) {
            next = findEditableCellInColumn(td, -1);
            enterEditMode = false; // Shift+Enter: move up, focus only
        } else {
            next = findAdjacentEditableCell(td, direction);
            enterEditMode = true; // Tab: move and enter edit (original behavior)
        }
        if (!next) return;
        if (enterEditMode) {
            next.click();
        } else {
            focusEditableCell(next);
        }
    }

    // --- Selection state ---
    let selectedCells = null; // Array of td elements for current selection
    let selectionStart = null; // Starting cell for shift-selection
    let lastFocusedCell = null; // Last cell focused (for shift-selection anchor)

    function clearSelection() {
        if (selectedCells) {
            selectedCells.forEach(function (td) {
                td.classList.remove('trt-cell-selected');
            });
        }
        selectedCells = null;
        selectionStart = null;
    }

    function updateSelection(cells) {
        clearSelection();
        selectedCells = cells;
        cells.forEach(function (td) {
            td.classList.add('trt-cell-selected');
        });
    }

    // --- Vertical navigation within column ---
    function findEditableCellInColumn(startTd, rowDelta) {
        const table = startTd.closest('table');
        if (!table) return null;
        const startTr = startTd.closest('tr');
        const field = startTd.dataset.field;
        if (!field) return null;
        const startRowIdx = Array.from(table.querySelectorAll('tbody tr')).indexOf(startTr);
        const targetRowIdx = startRowIdx + rowDelta;
        if (targetRowIdx < 0) return null;
        const rows = table.querySelectorAll('tbody tr');
        if (targetRowIdx >= rows.length) return null;
        const targetTr = rows[targetRowIdx];
        const targetTd = targetTr.querySelector('td[data-field="' + field + '"]');
        if (targetTd && !targetTd.__editing) return targetTd;
        return null;
    }

    function getFocusedEditableCell() {
        const cell = document.activeElement;
        if (!cell || cell.tagName !== 'TD') return null;
        if (cell.__editing) return null; // Skip while editing
        // Cell is editable if it has data-field (declarative) or was wired via makeCellEditable
        const isDeclarative = cell.dataset.field && cell.closest('table[data-editable]');
        const isWired = cell.classList.contains('trt-cell-editable');
        if (isDeclarative || isWired) return cell;
        return null;
    }

    // --- Handle arrow keys for navigation (when cell is focused, not editing) ---
    function focusEditableCell(td) {
        // Ensure td can receive focus
        if (td.tabIndex < 0) td.tabIndex = -1;
        td.focus();
    }

    function handleArrowNavigation(e) {
        const td = getFocusedEditableCell();
        if (!td) return;
        const table = td.closest('table');
        if (!table) return;

        let targetCell = null;
        if (e.key === 'ArrowUp') {
            targetCell = findEditableCellInColumn(td, -1);
        } else if (e.key === 'ArrowDown') {
            targetCell = findEditableCellInColumn(td, 1);
        } else if (e.key === 'ArrowLeft') {
            targetCell = findAdjacentEditableCell(td, -1);
        } else if (e.key === 'ArrowRight') {
            targetCell = findAdjacentEditableCell(td, 1);
        }

        if (targetCell) {
            e.preventDefault();
            focusEditableCell(targetCell);
        }
    }

    // --- Fill down implementation ---
    function fillDown() {
        const td = getFocusedEditableCell();
        if (!td) return;

        const table = td.closest('table');
        if (!table) return;
        const field = td.dataset.field;
        if (!field) return;

        const rows = Array.from(table.querySelectorAll('tbody tr'));
        const startRowIdx = Array.from(rows).indexOf(td.closest('tr'));
        if (startRowIdx < 0) return;

        // Determine source row: if a range is selected, use the topmost cell in this column;
        // otherwise use the cell in the row above the focused cell.
        let sourceRowIdx = -1;
        let endRowIdx = rows.length - 1;
        if (selectedCells && selectedCells.length > 0) {
            const sameCol = selectedCells.filter(function (s) {
                return s.dataset.field === field && s.closest('table') === table;
            });
            if (sameCol.length > 0) {
                const rowIdxs = sameCol.map(function (s) { return rows.indexOf(s.closest('tr')); });
                sourceRowIdx = Math.min.apply(null, rowIdxs);
                endRowIdx = Math.max.apply(null, rowIdxs);
            }
        }
        if (sourceRowIdx === -1) {
            sourceRowIdx = startRowIdx - 1; // cell directly above focus
        }
        if (sourceRowIdx < 0) return;

        const sourceTd = rows[sourceRowIdx].querySelector('td[data-field="' + field + '"]');
        if (!sourceTd) return;
        const currentValue = cellCurrentValue(sourceTd);
        const changes = [];

        for (let i = sourceRowIdx + 1; i <= endRowIdx; i++) {
            const tr = rows[i];
            const targetTd = tr.querySelector('td[data-field="' + field + '"]');
            if (!targetTd) continue;
            if (targetTd.dataset.value === currentValue) continue; // Skip unchanged

            changes.push({ td: targetTd, tr: tr, value: currentValue });
        }

        if (changes.length === 0) return;

        let savedCount = 0;
        let failedCount = 0;
        const resource = table.dataset.resource;
        const fullRecord = table.hasAttribute('data-full-record');
        const fieldConfig = readFieldConfig(table);
        const conf = fieldConfig[field];
        if (!conf) return;

        // Save each changed cell (one request per row, not per cell)
        changes.forEach(function (change) {
            const coerced = conf.type === 'number' ? Number(change.value) : change.value;
            const body = fullRecord
                ? buildFullRecordPayload(change.tr, fieldConfig, field, coerced)
                : (function () {
                      const o = {};
                      o[field] = coerced;
                      return o;
                  })();
            const recordId = change.tr.dataset.id;
            if (!recordId) return;

            putJson(resource + '/' + recordId, body)
                .then(function () {
                    savedCount++;
                    // Keep data-value in sync (covers select, number, text, and data-full-record)
                    if (change.td.dataset.value != null) change.td.dataset.value = String(change.value);
                    change.td.textContent = escapeHtml(change.value);
                    // Dispatch saved event
                    table.dispatchEvent(
                        new CustomEvent('trt:saved', {
                            detail: { td: change.td, tr: change.tr, field: field, value: change.value, recordId: recordId },
                        })
                    );
                    if (savedCount + failedCount === changes.length) {
                        // Show summary
                        const msg = 'Fill-down selesai: ' + savedCount + ' sel disimpan, ' + failedCount + ' gagal.';
                        console.log(msg);
                    }
                })
                .catch(function () {
                    failedCount++;
                    showCellError(change.td, 'Gagal fill-down.');
                    if (savedCount + failedCount === changes.length) {
                        const msg = 'Fill-down selesai: ' + savedCount + ' sel disimpan, ' + failedCount + ' gagal.';
                        console.log(msg);
                    }
                });
        });
    }

// --- Copy selection as TSV ---
    function copySelectionAsTSV() {
        if (!selectedCells || selectedCells.length === 0) return;

        const table = selectedCells[0].closest('table');
        const ths = Array.from(table.querySelectorAll('thead th'));

        // Map data-field to column index
        const fieldToCol = {};
        ths.forEach(function (th, i) {
            if (th.dataset.field) fieldToCol[th.dataset.field] = i;
        });

        // Find bounding box
        const selectedRows = selectedCells.map(function (td) { return td.closest('tr'); });
        const tbodyRows = Array.from(table.querySelectorAll('tbody tr'));
        const rowIndices = Array.from(new Set(selectedRows)).map(function (tr) {
            return tbodyRows.indexOf(tr);
        });
        const colIndices = selectedCells.map(function (td) {
            return fieldToCol[td.dataset.field];
        });
        const minCol = Math.min.apply(null, colIndices);
        const maxCol = Math.max.apply(null, colIndices);

        // Build rows TSV (no header for selection copy — Excel behavior)
        const rowsTsv = [];
        rowIndices.forEach(function (rowIdx) {
            const tr = tbodyRows[rowIdx];
            if (!tr) return;
            const rowVals = [];
            for (let c = minCol; c <= maxCol; c++) {
                const th = ths[c];
                const field = th ? th.dataset.field : null;
                const td = field ? tr.querySelector('td[data-field="' + field + '"]') : tr.cells[c];
                rowVals.push(td ? cellTextForCopy(td) : '');
            }
            rowsTsv.push(rowVals);
        });

        // Copy as TSV without header (selection-only behavior, like Excel)
        const lines = rowsTsv.map(function (row) { return row.map(tsvEscape).join('\t'); }).join('\n');
        copyText(lines);
    }

    // --- Paste TSV handler ---
    function handlePaste(e) {
        const td = getFocusedEditableCell();
        if (!td) return;

        const text = e.clipboardData && e.clipboardData.getData('text/plain');
        if (!text) return;

        const lines = text.split('\n').map(function (l) { return l.replace(/\r/g, ''); });
        if (lines.length === 0) return;

        const table = td.closest('table');
        if (!table) return;

        const resource = table.dataset.resource;
        const fullRecord = table.hasAttribute('data-full-record');
        const fieldConfig = readFieldConfig(table);
        const tbodyRows = Array.from(table.querySelectorAll('tbody tr'));

        const startTr = td.closest('tr');
        const startRowIdx = tbodyRows.indexOf(startTr);
        const field = td.dataset.field;
        const ths = Array.from(table.querySelectorAll('thead th'));
        const startColIdx = ths.findIndex(function (th) {
            return th.dataset.field === td.dataset.field;
        });

        if (startColIdx === -1) return;

        e.preventDefault();

        let cellsFilled = 0;
        let cellsSkipped = 0;
        let errors = [];

        // Collect changes grouped by <tr> (one request per row)
        const rowChanges = new Map();

        lines.forEach(function (line, lineOffset) {
            const cols = line.split('\t');
            const rowIdx = startRowIdx + lineOffset;
            if (rowIdx < 0 || rowIdx >= tbodyRows.length) return; // Stop at table boundary

            const tr = tbodyRows[rowIdx];
            const rowId = rowIdx;

            if (!rowChanges.has(rowId)) rowChanges.set(rowId, []);

            cols.forEach(function (colVal, colOffset) {
                const colIdx = startColIdx + colOffset;
                if (colIdx < 0 || colIdx >= ths.length) { cellsSkipped++; return; } // beyond table

                const th = ths[colIdx];
                if (th.dataset.readonly) { cellsSkipped++; return; } // skip readonly

                const colField = th.dataset.field;
                if (!colField) { cellsSkipped++; return; }

                const targetTd = tr.querySelector('td[data-field="' + colField + '"]');
                if (!targetTd) { cellsSkipped++; return; }

                if (targetTd.dataset.value === colVal || targetTd.textContent.trim() === colVal) return; // no change
                if (targetTd.__editing) return;

                const conf = fieldConfig[colField];
                if (!conf) return;

                const coerced = conf.type === 'number' ? (colVal === '' ? '' : Number(colVal)) : colVal;
                rowChanges.get(rowId).push({ td: targetTd, field: colField, value: coerced, type: conf.type });
            });
        });

        // Filter out rows with no changes
        const rowsToProcess = [];
        rowChanges.forEach(function (changes, rowId) {
            if (changes.length > 0) rowsToProcess.push({ rowId: rowId, tr: tbodyRows[rowId], changes: changes });
        });

        let savedCount = 0;
        let failedCount = 0;
        let totalChanges = 0;

        rowsToProcess.forEach(function (rc) {
            totalChanges += rc.changes.length;
            const recordId = rc.tr.dataset.id;
            if (!recordId) return;

            let body;
            if (fullRecord) {
                // Build full record payload (merge changes into current values)
                body = {};
                rc.tr.querySelectorAll('td[data-field]').forEach(function (td) {
                    const f = td.dataset.field;
                    const change = rc.changes.find(function (c) { return c.field === f; });
                    body[f] = change ? change.value : cellCurrentValue(td);
                });
            } else {
                body = {};
                rc.changes.forEach(function (c) { body[c.field] = c.value; });
            }

            putJson(resource + '/' + recordId, body)
                .then(function () {
                    // Update DOM to reflect saved values
                    rc.changes.forEach(function (change) {
                        if (change.td.dataset.value != null) change.td.dataset.value = String(change.value);
                        change.td.textContent = change.value;
                    });
                    table.dispatchEvent(
                        new CustomEvent('trt:saved', {
                            detail: { tr: rc.tr, recordId: recordId, source: 'paste' },
                        })
                    );
                    savedCount += rc.changes.length;
                    if (savedCount + failedCount === totalChanges) {
                        console.log('Paste selesai: ' + savedCount + ' sel terisi, ' + cellsSkipped + ' dilewati, ' + failedCount + ' gagal.');
                    }
                })
                .catch(function (err) {
                    failedCount += rc.changes.length;
                    const message = (err && err.message) || 'Gagal menyimpan.';
                    rc.changes.forEach(function (change) {
                        showCellError(change.td, message);
                    });
                    if (savedCount + failedCount === totalChanges) {
                        console.log('Paste selesai: ' + savedCount + ' sel terisi, ' + cellsSkipped + ' dilewati, ' + failedCount + ' gagal.');
                    }
                });
        });

        // Show summary immediately if nothing to process
        if (totalChanges === 0) {
            console.log('Paste selesai: 0 sel terisi, ' + cellsSkipped + ' dilewati.');
        }
    }

    // --- Selection with Shift+Click and Shift+Arrow ---
    function updateCellFocus(td, shiftKey) {
        if (!shiftKey) {
            clearSelection();
            lastFocusedCell = td;
            return;
        }

        // Shift held - extend selection (anchored at lastFocusedCell / selectionStart)
        if (!selectionStart) {
            selectionStart = lastFocusedCell || td;
            selectedCells = [selectionStart];
            if (selectionStart !== td) selectedCells.push(td);
            selectionStart.classList.add('trt-cell-selected');
            if (td !== selectionStart) td.classList.add('trt-cell-selected');
            return;
        }

        const table = td.closest('table');
        const startTr = selectionStart.closest('tr');
        const endTr = td.closest('tr');

        const startRowIdx = Array.from(table.querySelectorAll('tbody tr')).indexOf(startTr);
        const endRowIdx = Array.from(table.querySelectorAll('tbody tr')).indexOf(endTr);

        const startCol = Array.from(table.querySelectorAll('thead th')).findIndex(function (th) {
            return th.dataset.field === selectionStart.dataset.field;
        });
        const endCol = Array.from(table.querySelectorAll('thead th')).findIndex(function (th) {
            return th.dataset.field === td.dataset.field;
        });

        const minRow = Math.min(startRowIdx, endRowIdx);
        const maxRow = Math.max(startRowIdx, endRowIdx);
        const minCol = Math.min(startCol, endCol);
        const maxCol = Math.max(startCol, endCol);

        clearSelection();
        selectedCells = [];

        for (let r = minRow; r <= maxRow; r++) {
            const tr = table.querySelectorAll('tbody tr')[r];
            for (let c = minCol; c <= maxCol; c++) {
                const th = table.querySelectorAll('thead th')[c];
                if (th && !th.dataset.readonly) {
                    const colField = th.dataset.field;
                    if (colField) {
                        const cellTd = tr.querySelector('td[data-field="' + colField + '"]');
                        if (cellTd && !cellTd.classList.contains('trt-cell-editing')) {
                            cellTd.classList.add('trt-cell-selected');
                            selectedCells.push(cellTd);
                        }
                    }
                }
            }
        }
    }

    // ============ Declarative global editable-table mechanism ============
    // See the top-of-file docblock for the full attribute contract.

    const optionsRegistry = {};

    function setOptions(name, list) {
        optionsRegistry[name] = list || [];
    }

    function getOptions(name) {
        return optionsRegistry[name] || [];
    }

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    function readFieldConfig(table) {
        const config = {};
        table.querySelectorAll('thead th[data-field]').forEach(function (th) {
            config[th.dataset.field] = {
                type: th.dataset.type || 'text',
                optionsName: th.dataset.options || null,
                step: th.dataset.step || null,
                money: th.dataset.money != null,
            };
        });
        return config;
    }

    function cellCurrentValue(td) {
        // data-value is the authoritative raw value whenever the cell's displayed text
        // isn't the raw value itself -- a select's option id vs its label, or a text
        // field showing a "-" placeholder for a null/empty value. Falls back to
        // textContent (the common case: what you see is what's stored).
        return td.dataset.value != null ? td.dataset.value : td.textContent.trim();
    }

    function buildFullRecordPayload(tr, fieldConfig, changedField, changedValue) {
        const payload = {};
        tr.querySelectorAll('td[data-field]').forEach(function (td) {
            const field = td.dataset.field;
            const conf = fieldConfig[field] || {};
            payload[field] = field === changedField ? changedValue : cellCurrentValue(td);
        });
        return payload;
    }

    function csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.content : '';
    }

    function putJson(url, body) {
        return fetch(url, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'Accept': 'application/json',
            },
            body: JSON.stringify(body),
        }).then(function (res) {
            if (res.ok) return res.json();
            return res
                .json()
                .catch(function () {
                    return {};
                })
                .then(function (err) {
                    if (res.status === 422 && err.errors) {
                        const firstField = Object.keys(err.errors)[0];
                        throw { message: err.errors[firstField][0] };
                    }
                    throw { message: err.message || 'Gagal menyimpan perubahan.' };
                });
        });
    }

    /**
     * Wires ONE <table data-editable> via a single delegated click listener, so rows
     * rendered/replaced later (tbody.innerHTML = ...) are automatically covered -- no
     * per-row or per-render re-init needed. Called automatically for every
     * table[data-editable] already in the document at load time; call it yourself only for
     * a <table> element inserted into the page after that.
     */
    function initEditableTable(table) {
        if (table.__editableTableInit) return;
        table.__editableTableInit = true;
        injectClickEditStyles();

        const resource = table.dataset.resource;
        const fullRecord = table.hasAttribute('data-full-record');

        table.addEventListener('click', function (e) {
            const td = e.target.closest('td[data-field]');
            if (!td || !table.contains(td) || td.__editing) return;
            if (e.target.closest('button, a, input, select, textarea')) return;

            // Shift+click: extend selection (no edit mode)
            if (e.shiftKey) {
                if (td.tabIndex < 0) td.tabIndex = -1;
                updateCellFocus(td, true);
                td.focus();
                return;
            }

            // Regular click: clear any selection, then enter edit mode
            updateCellFocus(td, false);

            const tr = td.closest('tr');
            const recordId = tr && tr.dataset.id;
            if (!recordId) return;

            const fieldConfig = readFieldConfig(table);
            const field = td.dataset.field;
            const conf = fieldConfig[field];
            if (!conf) return;

            // Ensure td can receive focus (for arrow navigation after edit)
            if (td.tabIndex < 0) td.tabIndex = -1;
            td.focus();

            enterCellEditMode(td, {
                type: conf.type,
                options: conf.type === 'select' ? getOptions(conf.optionsName) : undefined,
                step: conf.step,
                money: conf.money,
                getValue: function () {
                    return cellCurrentValue(td);
                },
                onSave: function (value) {
                    const coerced = conf.type === 'number' ? Number(value) : value;
                    const body = fullRecord
                        ? buildFullRecordPayload(tr, fieldConfig, field, coerced)
                        : (function () {
                              const o = {};
                              o[field] = coerced;
                              return o;
                          })();
                    return putJson(resource + '/' + recordId, body);
                },
                onSaved: function (value, saved) {
                    if (conf.type === 'select' || conf.type === 'date') td.dataset.value = String(value);
                    table.dispatchEvent(
                        new CustomEvent('trt:saved', {
                            detail: { td: td, tr: tr, field: field, value: value, record: saved, recordId: recordId },
                        })
                    );
                },
                formatDisplay:
                    conf.type === 'select'
                        ? function (value) {
                              const opt = getOptions(conf.optionsName).find(function (o) {
                                  return String(o.value) === String(value);
                              });
                              return escapeHtml(opt ? opt.label : value);
                          }
                        : undefined,
            });
        });
    }

    function autoInitEditableTables() {
        document.querySelectorAll('table[data-editable]').forEach(initEditableTable);
    }

    // Global keyboard handler for Excel-like features
    document.addEventListener('keydown', function (e) {
        // Only active when an editable td is focused (not an input inside it)
        const td = getFocusedEditableCell();
        if (!td) return;

        const table = td.closest('table');
        if (!table) return;

        // Shift+Arrow: Extend selection
        if (e.shiftKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown' ||
            e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
            e.preventDefault();
            // Move focus first
            handleArrowNavigation(e);
            // Then extend selection from anchor
            const newTd = getFocusedEditableCell();
            if (newTd) updateCellFocus(newTd, true);
            return;
        }

        // Arrow navigation (no edit mode)
        if (e.key === 'ArrowUp' || e.key === 'ArrowDown' ||
            e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
            if (!e.shiftKey) {
                handleArrowNavigation(e);
                // Update anchor after moving focus
                const newTd = getFocusedEditableCell();
                if (newTd) updateCellFocus(newTd, false);
            }
            return;
        }

        // Ctrl+D: Fill down
        if (e.ctrlKey && !e.shiftKey && e.key === 'd') {
            e.preventDefault();
            fillDown();
            return;
        }

        // Ctrl+C: Copy selection as TSV
        if (e.ctrlKey && !e.shiftKey && e.key === 'c') {
            e.preventDefault();
            if (selectedCells && selectedCells.length > 0) {
                copySelectionAsTSV();
            }
            return;
        }
    });

    // Paste handler
    document.addEventListener('paste', function (e) {
        // Only handle paste when an editable cell is focused
        if (!getFocusedEditableCell()) return;
        handlePaste(e);
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', autoInitEditableTables);
    } else {
        autoInitEditableTables();
    }

    window.TableRowTools = {
        copyText: copyText,
        copyRowsTSV: copyRowsTSV,
        copyTableAsTSV: copyTableAsTSV,
        makeCellCopyable: makeCellCopyable,
        makeCellEditable: makeCellEditable,
        setOptions: setOptions,
        getOptions: getOptions,
        initEditableTable: initEditableTable,
    };
})();
