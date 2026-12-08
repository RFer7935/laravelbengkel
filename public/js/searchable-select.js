/**
 * SearchableSelect — progressive-enhancement typeahead combobox.
 * Reusable, standalone, no build step or dependency (plain <script src>).
 * Treat this file as a stable API for other pages/workers to consume —
 * do not fork or edit in place; ask for a new option instead.
 *
 * WHAT IT DOES
 * Wraps an existing native <select> with a text input + keyboard-navigable
 * dropdown list, positioned via a small wrapper <div class="relative">
 * inserted around the original <select>. The native <select> element is
 * NOT removed — it stays in the DOM, visually hidden (absolute + opacity 0),
 * and its `.value` and `change` event are kept in sync with what the user
 * picks. This means any existing code that reads
 * `document.getElementById('my-select').value` or listens for `change`
 * on it keeps working completely unchanged — you only add one call to
 * `enhance()`, nothing else in your page needs to change.
 *
 * GRACEFUL DEGRADATION
 * This is a plain <script src="...">, loaded after the native <select> is
 * already rendered and fully functional in the HTML. If the script fails
 * to load or throws before `enhance()` runs (network error, blocked,
 * ad-blocker, etc.), the native <select> is simply never touched and
 * remains a normal, fully usable dropdown. No other code needs a fallback
 * path — the degrade case IS the pre-enhancement DOM state.
 *
 * HOW TO USE (no edits to this file needed)
 * 1. Include the script once per page, before your own inline <script>:
 *      <script src="{{ asset('js/searchable-select.js') }}"></script>
 * 2. Make sure the target <select> already exists in the DOM with its
 *    <option value="..">Label</option> children populated (or populate
 *    them later — enhance() reads live from `select.options`, so it's
 *    safe to call enhance() once at page load and rebuild the <option>
 *    list afterwards, e.g. after an AJAX reload).
 * 3. Call `SearchableSelect.enhance(selectEl, opts)` once per select.
 *    Calling it twice on the same element is a no-op (idempotent, checks
 *    `select.__searchableEnhanced`).
 *
 * `opts` (all optional):
 *   - fetchRemote(term) -> Promise<Array<{value, label}>>
 *       When provided, search goes server-side instead of filtering the
 *       select's own <option> list client-side. Use this for long lists
 *       (e.g. products) via an existing search endpoint — do not add a
 *       new endpoint just for this; reuse what already exists.
 *       Called on focus (with the current input text) and on every
 *       debounced keystroke. Any thrown/rejected error renders an empty
 *       "Tidak ada hasil" list — the combobox never breaks the page.
 *   - onSelect(item)      -> called with {value, label} after a pick.
 *   - debounce             -> ms, default 250.
 *   - placeholder           -> input placeholder text. Falls back to the
 *                              select's own `data-placeholder` attribute,
 *                              then a generic Indonesian default.
 *   - inputClassName        -> CSS classes for the generated <input>.
 *                              Defaults to a Tailwind style matching this
 *                              project's existing form inputs; pass this
 *                              if your page uses a different input style.
 *
 * KEYBOARD / A11Y
 * ArrowDown/ArrowUp move the highlighted option (opens the list if
 * closed), Enter selects the highlighted option, Escape closes the list
 * and reverts the input text to the current selection. Click-outside
 * also closes the list. The input has `role="combobox"` and
 * `aria-expanded` toggled with the list.
 *
 * EXAMPLES
 *   // Client-side filter over an already-loaded <select> (small/medium
 *   // reference lists — categories, brands, racks, units, etc.):
 *   SearchableSelect.enhance(document.getElementById('prod-category'));
 *
 *   // Server-side search for long lists, reusing an existing endpoint:
 *   SearchableSelect.enhance(document.getElementById('prod-product'), {
 *     fetchRemote: async (term) => {
 *       const res = await fetch('/api/products/search?q=' + encodeURIComponent(term));
 *       const rows = await res.json();
 *       return rows.map(p => ({ value: p.id, label: p.name + (p.sku ? ' (' + p.sku + ')' : '') }));
 *     },
 *   });
 */
(function () {
    function enhance(select, opts) {
        if (!select || select.__searchableEnhanced) return;
        opts = opts || {};
        select.__searchableEnhanced = true;

        const wrapper = document.createElement('div');
        wrapper.className = 'relative searchable-select-wrapper';
        select.parentNode.insertBefore(wrapper, select);
        wrapper.appendChild(select);

        // Keep the select in the DOM (form-compatible, screen-reader fallback)
        // but visually replaced by the text input below.
        select.style.position = 'absolute';
        select.style.opacity = '0';
        select.style.height = '0';
        select.style.width = '0';
        select.style.overflow = 'hidden';
        select.style.pointerEvents = 'none';
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        const input = document.createElement('input');
        input.type = 'text';
        input.autocomplete = 'off';
        input.role = 'combobox';
        input.setAttribute('aria-expanded', 'false');
        input.placeholder = opts.placeholder || select.getAttribute('data-placeholder') || 'Cari atau pilih...';
        input.className = opts.inputClassName ||
            'w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all';
        wrapper.appendChild(input);

        const list = document.createElement('ul');
        list.className = 'hidden absolute z-40 mt-1 w-full max-h-56 overflow-y-auto bg-white border border-slate-200 rounded-xl shadow-lg text-sm py-1';
        wrapper.appendChild(list);

        let currentOptions = [];
        let highlighted = -1;
        let debounceTimer = null;

        function syncLabelFromSelect() {
            const opt = select.options[select.selectedIndex];
            input.value = opt && opt.value !== '' ? opt.textContent.trim() : '';
        }
        syncLabelFromSelect();

        function baseOptions() {
            return Array.from(select.options)
                .filter((o) => o.value !== '')
                .map((o) => ({ value: o.value, label: o.textContent.trim() }));
        }

        function closeList() {
            list.classList.add('hidden');
            input.setAttribute('aria-expanded', 'false');
        }

        function renderList(items) {
            currentOptions = items;
            highlighted = -1;
            list.innerHTML = '';
            if (!items.length) {
                const li = document.createElement('li');
                li.className = 'px-3 py-2 text-slate-400 text-xs';
                li.textContent = 'Tidak ada hasil';
                list.appendChild(li);
            } else {
                items.forEach((item, idx) => {
                    const li = document.createElement('li');
                    li.className = 'px-3 py-2 cursor-pointer hover:bg-emerald-50 text-slate-700';
                    li.textContent = item.label;
                    li.dataset.idx = String(idx);
                    li.addEventListener('mousedown', function (e) {
                        e.preventDefault();
                        choose(item);
                    });
                    list.appendChild(li);
                });
            }
            list.classList.remove('hidden');
            input.setAttribute('aria-expanded', 'true');
        }

        function choose(item) {
            select.value = item.value;
            input.value = item.label;
            closeList();
            select.dispatchEvent(new Event('change', { bubbles: true }));
            if (opts.onSelect) opts.onSelect(item);
        }

        async function search(term) {
            if (opts.fetchRemote) {
                try {
                    const remote = await opts.fetchRemote(term);
                    renderList(remote || []);
                } catch (e) {
                    renderList([]);
                }
                return;
            }
            const t = term.toLowerCase();
            const items = t
                ? baseOptions().filter((o) => o.label.toLowerCase().includes(t))
                : baseOptions();
            renderList(items);
        }

        // On open show the FULL list (not filtered by the current label), keep the
        // current option highlighted and select the text so typing replaces it.
        async function openAll() {
            await search(opts.fetchRemote ? input.value : '');
            const idx = currentOptions.findIndex((o) => String(o.value) === String(select.value));
            if (idx >= 0) {
                highlighted = idx;
                updateHighlight(list.querySelectorAll('li[data-idx]'));
            }
            input.select();
        }

        input.addEventListener('focus', openAll);
        // Focus does not fire again when the list was closed (Escape/pick) while still focused.
        input.addEventListener('click', function () {
            if (list.classList.contains('hidden')) openAll();
        });

        input.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            const term = input.value;
            debounceTimer = setTimeout(function () {
                search(term);
            }, opts.debounce || 250);
        });

        input.addEventListener('keydown', function (e) {
            if (list.classList.contains('hidden') && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                search(input.value);
                return;
            }
            const items = list.querySelectorAll('li[data-idx]');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                highlighted = Math.min(highlighted + 1, items.length - 1);
                updateHighlight(items);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                highlighted = Math.max(highlighted - 1, 0);
                updateHighlight(items);
            } else if (e.key === 'Enter') {
                if (highlighted >= 0 && currentOptions[highlighted]) {
                    e.preventDefault();
                    choose(currentOptions[highlighted]);
                }
            } else if (e.key === 'Escape') {
                closeList();
                syncLabelFromSelect();
            }
        });

        function updateHighlight(items) {
            items.forEach(function (li, i) {
                li.classList.toggle('bg-emerald-100', i === highlighted);
            });
            if (items[highlighted]) items[highlighted].scrollIntoView({ block: 'nearest' });
        }

        document.addEventListener('click', function (e) {
            if (!wrapper.contains(e.target)) {
                closeList();
                syncLabelFromSelect();
            }
        });

        // If some other script sets select.value programmatically, reflect it.
        select.addEventListener('change', function () {
            if (document.activeElement !== input) syncLabelFromSelect();
        });

        select.__searchableRefresh = syncLabelFromSelect;
    }

    window.SearchableSelect = { enhance: enhance };
})();
