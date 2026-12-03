/**
 * form-ux.js - UX global form (K96d). Vanilla JS, tanpa dependensi, dimuat dari partials/head.blade.php.
 *
 *  <input data-rupiah>      tampil 100.000 saat diketik; el.value tetap angka polos ("100000");
 *                           el.value = 100000 tampil "100.000"; submit native mengirim angka polos.
 *                           Bulat saja. Negatif hanya bila ada atribut data-rupiah-negative.
 *  <select data-searchable> diubah jadi kotak ketik-untuk-menyaring, daftar terbuka ke bawah.
 *                           <select> asli tetap di DOM (sumber nilai + event change/input).
 *
 * Elemen yang muncul belakangan ditangani MutationObserver. Init idempoten.
 */
(function () {
    'use strict';
    if (window.FormUX) return;

    var inputDesc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    var selValueDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
    var selIndexDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
    var MAX_ITEMS = 150;

    // Kelas ditulis di sini (bukan Tailwind) supaya tidak tergantung hasil build CSS.
    var css = document.createElement('style');
    css.textContent =
        'select[data-fux]{position:absolute!important;opacity:0!important;pointer-events:none!important;width:1px!important;height:1px!important;}' +
        '.fux-list{position:fixed;z-index:99999;background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 10px 30px rgba(15,23,42,.18);overflow-y:auto;overscroll-behavior:contain;padding:4px 0;font-size:13px;line-height:1.35;display:none;-webkit-overflow-scrolling:touch}' +
        '.fux-item{padding:9px 12px;cursor:pointer;color:#334155;white-space:normal;word-break:break-word;overflow-wrap:anywhere}' +
        '.fux-item[aria-selected="true"]{background:#ecfdf5;font-weight:600}' +
        '.fux-item.fux-hl{background:#d1fae5}' +
        '.fux-item.fux-dis{color:#94a3b8;cursor:not-allowed}' +
        '.fux-group{padding:6px 12px 2px;font-size:10px;font-weight:700;text-transform:uppercase;color:#94a3b8}' +
        '.fux-note{padding:8px 12px;font-size:12px;color:#94a3b8}' +
        'input.fux-input{text-overflow:ellipsis;cursor:text}';
    document.head.appendChild(css);

    /* ---------------------------------------------------------------- rupiah */

    function digitsOf(s) { return String(s).replace(/\D/g, ''); }

    function fmt(digits, neg) {
        return (neg ? '-' : '') + digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function wantsNeg(el) { return el.hasAttribute('data-rupiah-negative'); }

    // Teks tampilan dari teks yang diketik pengguna (atau dari nilai tampilan yang sudah berformat).
    function display(el, raw) {
        var neg = wantsNeg(el) && /^\s*-/.test(raw);
        var d = digitsOf(raw).replace(/^0+(?=\d)/, '');
        return d === '' ? (neg ? '-' : '') : fmt(d, neg);
    }

    // Nilai yang diberikan kode (el.value = x) = angka polos, mis. 100000 atau "100000.00".
    function displayFromPlain(el, v) {
        var s = v == null ? '' : String(v).trim();
        if (s === '') return '';
        var n = Number(s);
        if (!isFinite(n)) return display(el, s);
        var neg = wantsNeg(el) && n < 0;
        return fmt(Math.abs(Math.round(n)).toFixed(0), neg);
    }

    function initRupiah(el) {
        if (el.__fuxR) return;
        el.__fuxR = true;
        // Klon (cloneNode) membawa nilai yang sudah berformat; atribut value dari Blade masih polos.
        var raw = inputDesc.get.call(el);
        var cloned = el.hasAttribute('data-fux-r');
        el.setAttribute('data-fux-r', '1');
        if (el.type === 'number') el.type = 'text'; // type=number tidak bisa memuat titik
        el.setAttribute('inputmode', wantsNeg(el) ? 'text' : 'numeric');
        if (!el.getAttribute('autocomplete')) el.setAttribute('autocomplete', 'off');

        Object.defineProperty(el, 'value', {
            configurable: true,
            get: function () {
                var r = inputDesc.get.call(this);
                return r === '-' ? '' : r.replace(/\./g, '');
            },
            set: function (v) {
                var out = displayFromPlain(this, v);
                inputDesc.set.call(this, out);
                this.__prevDigits = digitsOf(out);
            }
        });
        var first = cloned ? display(el, raw) : displayFromPlain(el, raw);
        inputDesc.set.call(el, first);
        el.__prevDigits = digitsOf(first);

        el.addEventListener('input', function (e) {
            var cur = inputDesc.get.call(el);
            var pos = el.selectionStart == null ? cur.length : el.selectionStart;
            var before = digitsOf(cur.slice(0, pos)).length;
            var d = digitsOf(cur);
            // Backspace/Delete tepat pada titik ribuan: hapus angka di sebelahnya, bukan titiknya saja.
            if (d === el.__prevDigits && d !== '') {
                if (e.inputType === 'deleteContentBackward' && before > 0) { d = d.slice(0, before - 1) + d.slice(before); before--; }
                else if (e.inputType === 'deleteContentForward') { d = d.slice(0, before) + d.slice(before + 1); }
                cur = (/^\s*-/.test(cur) ? '-' : '') + d;
            }
            var out = display(el, cur);
            if (out !== inputDesc.get.call(el)) {
                inputDesc.set.call(el, out);
                var i = 0, n = before;
                for (; i < out.length && n > 0; i++) if (/\d/.test(out[i])) n--;
                if (out[0] === '-' && pos > 0 && i < 1) i = 1;
                try { el.setSelectionRange(i, i); } catch (err) { /* abaikan */ }
            }
            el.__prevDigits = digitsOf(out);
        });
        el.addEventListener('blur', function () {
            if (inputDesc.get.call(el) === '-') inputDesc.set.call(el, '');
        });
    }

    // Kirim angka polos pada submit native / new FormData(form).
    document.addEventListener('formdata', function (e) {
        var form = e.target;
        if (!form || !form.querySelectorAll) return;
        var byName = {};
        form.querySelectorAll('input[data-rupiah][name]').forEach(function (el) {
            if (el.disabled) return;
            (byName[el.name] = byName[el.name] || []).push(el);
        });
        Object.keys(byName).forEach(function (name) {
            var els = byName[name];
            // shortcut: nama ganda yang dicampur dengan input non-rupiah dilewati, naikkan bila perlu.
            if (form.querySelectorAll('[name="' + name.replace(/"/g, '\\"') + '"]').length !== els.length) return;
            e.formData.delete(name);
            els.forEach(function (el) { e.formData.append(name, el.value); });
        });
    });

    /* ------------------------------------------------------------ searchable */

    var openUI = null; // satu daftar terbuka dalam satu waktu

    function initSearchable(select) {
        if (select.__fux || select.multiple) return;
        // Klon dari select yang sudah ditingkatkan: buang input kembarannya.
        var prev = select.previousElementSibling;
        if (prev && prev.classList.contains('fux-input')) prev.remove();
        select.removeAttribute('data-fux');
        select.removeAttribute('aria-hidden');

        var input = document.createElement('input');
        input.type = 'text';
        input.className = select.className + ' fux-input';
        input.style.cssText = select.style.cssText;
        input.setAttribute('autocomplete', 'off');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-autocomplete', 'list');
        input.placeholder = select.getAttribute('data-placeholder') || 'Ketik untuk mencari...';
        if (select.title) input.title = select.title;

        var list = document.createElement('div');
        list.className = 'fux-list';
        list.setAttribute('role', 'listbox');
        document.body.appendChild(list);

        select.before(input);
        select.setAttribute('data-fux', '1');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;
        select.__fux = true;

        var items = [];      // item yang tampil: {opt, el}
        var hl = -1;
        var dirty = false;   // pengguna sudah mengetik -> daftar disaring

        function selectedLabel() {
            var o = select.options[selectIndex()];
            return o ? o.textContent.trim() : '';
        }
        function selectIndex() { return selIndexDesc.get.call(select); }

        function syncState() {
            input.disabled = select.disabled;
            var hidden = getComputedStyle(select).display === 'none';
            input.style.display = hidden ? 'none' : (select.style.display || '');
            if (!input.disabled) input.setCustomValidity(select.required && select.value === '' ? 'Pilih salah satu.' : '');
        }
        function syncLabel() {
            if (document.activeElement !== input || !dirty) input.value = selectedLabel();
            syncState();
        }

        function build() {
            var term = dirty ? input.value.toLowerCase().split(/\s+/).filter(Boolean) : [];
            var rows = [], total = 0, group = null;
            list.textContent = '';
            items = [];
            Array.prototype.forEach.call(select.options, function (o) {
                if (o.hidden) return;
                var label = o.textContent.trim();
                var low = label.toLowerCase();
                if (!term.every(function (t) { return low.indexOf(t) !== -1; })) return;
                total++;
                if (items.length >= MAX_ITEMS) return;
                var g = o.parentNode.tagName === 'OPTGROUP' ? o.parentNode.label : null;
                if (g && g !== group) {
                    var gh = document.createElement('div');
                    gh.className = 'fux-group';
                    gh.textContent = g;
                    list.appendChild(gh);
                }
                group = g;
                var el = document.createElement('div');
                el.className = 'fux-item' + (o.disabled ? ' fux-dis' : '');
                el.setAttribute('role', 'option');
                el.setAttribute('aria-selected', o === select.options[selectIndex()] ? 'true' : 'false');
                el.textContent = label || ' ';
                items.push({ opt: o, el: el });
                list.appendChild(el);
            });
            if (!items.length) {
                var none = document.createElement('div');
                none.className = 'fux-note';
                none.textContent = 'Tidak ada hasil';
                list.appendChild(none);
            } else if (total > items.length) {
                var more = document.createElement('div');
                more.className = 'fux-note';
                more.textContent = 'Menampilkan ' + items.length + ' dari ' + total + ' - ketik lebih lengkap untuk mempersempit';
                list.appendChild(more);
            }
            var si = items.findIndex(function (x) { return x.opt === select.options[selectIndex()]; });
            setHl(dirty ? items.findIndex(function (x) { return !x.opt.disabled; }) : si, true);
        }

        function place() {
            var r = input.getBoundingClientRect();
            var vh = window.visualViewport ? window.visualViewport.height : window.innerHeight;
            var space = vh - r.bottom - 8;
            if (space < 140) { // hampir di dasar layar: gulirkan kolom ke atas supaya daftar tetap ke bawah
                input.scrollIntoView({ block: 'start' });
                r = input.getBoundingClientRect();
                space = vh - r.bottom - 8;
            }
            var w = Math.max(r.width, 220);
            list.style.width = Math.min(w, window.innerWidth - 16) + 'px';
            list.style.left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8)) + 'px';
            list.style.top = (r.bottom + 2) + 'px';
            list.style.maxHeight = Math.max(140, Math.min(320, space)) + 'px';
        }

        function setHl(i, scroll) {
            if (hl >= 0 && items[hl]) items[hl].el.classList.remove('fux-hl');
            hl = i;
            if (hl >= 0 && items[hl]) {
                items[hl].el.classList.add('fux-hl');
                if (scroll) items[hl].el.scrollIntoView({ block: 'nearest' });
            }
        }

        function open() {
            if (input.disabled) return;
            if (openUI && openUI !== api) openUI.close();
            build();
            list.style.display = 'block';
            input.setAttribute('aria-expanded', 'true');
            place();
            openUI = api;
        }
        function close() {
            list.style.display = 'none';
            input.setAttribute('aria-expanded', 'false');
            dirty = false;
            input.value = selectedLabel();
            if (openUI === api) openUI = null;
        }
        function isOpen() { return list.style.display === 'block'; }

        function choose(opt) {
            if (!opt || opt.disabled) return;
            var changed = select.value !== opt.value;
            selValueDesc.set.call(select, opt.value);
            close();
            if (changed) {
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            syncState();
        }

        input.addEventListener('focus', function () { input.select(); open(); });
        input.addEventListener('click', function () { if (!isOpen()) open(); });
        input.addEventListener('input', function () { dirty = true; if (!isOpen()) open(); else { build(); } });
        input.addEventListener('blur', close);
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!isOpen()) { open(); return; }
                var step = e.key === 'ArrowDown' ? 1 : -1, i = hl;
                do { i += step; } while (items[i] && items[i].opt.disabled);
                if (items[i]) setHl(i, true);
            } else if (e.key === 'Enter') {
                if (isOpen()) { e.preventDefault(); if (items[hl]) choose(items[hl].opt); }
            } else if (e.key === 'Escape') {
                if (isOpen()) { e.preventDefault(); e.stopPropagation(); close(); }
            }
        });
        list.addEventListener('mousedown', function (e) {
            e.preventDefault(); // jaga fokus di input; juga dipakai untuk geser scrollbar daftar
            var t = e.target.closest('.fux-item');
            if (!t) return;
            var x = items.find(function (it) { return it.el === t; });
            if (x) choose(x.opt);
        });
        function reposition() { if (isOpen()) place(); }
        window.addEventListener('resize', reposition);
        window.addEventListener('scroll', reposition, true);

        // Label ikut berubah bila kode mengisi ulang <option> atau mengubah value/selectedIndex.
        new MutationObserver(function () { syncLabel(); if (isOpen()) build(); })
            .observe(select, { childList: true, subtree: true, characterData: true });
        new MutationObserver(syncState)
            .observe(select, { attributes: true, attributeFilter: ['class', 'hidden', 'disabled', 'required'] });
        Object.defineProperty(select, 'value', {
            configurable: true,
            get: function () { return selValueDesc.get.call(this); },
            set: function (v) { selValueDesc.set.call(this, v); syncLabel(); }
        });
        Object.defineProperty(select, 'selectedIndex', {
            configurable: true,
            get: function () { return selIndexDesc.get.call(this); },
            set: function (v) { selIndexDesc.set.call(this, v); syncLabel(); }
        });
        select.addEventListener('change', syncLabel);
        select.addEventListener('focus', function () { input.focus(); }); // label for= / select.focus()

        var api = { close: close, destroy: function () { close(); input.remove(); list.remove(); } };
        select.__fuxApi = api;
        select.__fuxSync = syncLabel;
        input.value = selectedLabel();
        syncState();
    }

    /* ------------------------------------------------------------------ init */

    function init(root) {
        if (!root || root.nodeType !== 1 && root.nodeType !== 9) return;
        if (root.nodeType === 1) {
            if (root.matches('input[data-rupiah]')) initRupiah(root);
            else if (root.matches('select[data-searchable]')) initSearchable(root);
        }
        root.querySelectorAll('input[data-rupiah], select[data-searchable]').forEach(function (el) {
            if (el.tagName === 'INPUT') initRupiah(el); else initSearchable(el);
        });
    }

    document.addEventListener('reset', function (e) {
        var form = e.target;
        setTimeout(function () {
            form.querySelectorAll('input[data-rupiah]').forEach(function (el) {
                if (el.__fuxR) el.value = inputDesc.get.call(el);
            });
            form.querySelectorAll('select[data-searchable]').forEach(function (el) {
                if (el.__fuxSync) el.__fuxSync();
            });
        }, 0);
    });

    new MutationObserver(function (muts) {
        muts.forEach(function (m) {
            m.addedNodes.forEach(init);
            m.removedNodes.forEach(function (n) {
                if (n.nodeType !== 1) return;
                var gone = n.matches('select[data-searchable]') ? [n] : [];
                n.querySelectorAll && n.querySelectorAll('select[data-searchable]').forEach(function (s) { gone.push(s); });
                // Dicek tertunda: node yang hanya dipindah tempat masih terpasang di dokumen.
                gone.forEach(function (s) {
                    setTimeout(function () {
                        if (s.__fuxApi && !s.isConnected) { s.__fuxApi.destroy(); s.__fuxApi = null; }
                    }, 0);
                });
            });
        });
    }).observe(document.documentElement, { childList: true, subtree: true });

    // Foto > 1,5 MB (umumnya foto HP) dikecilkan di browser sebelum diunggah; server tetap memadatkan ke <= 5 MB.
    async function shrinkImage(file, maxSide, quality) {
        if (!file || !/^image\//.test(file.type) || file.size <= 1.5 * 1024 * 1024) return file;
        try {
            var bmp = await createImageBitmap(file);
            var sc = Math.min(1, (maxSide || 1600) / Math.max(bmp.width, bmp.height));
            var cv = document.createElement('canvas');
            cv.width = Math.round(bmp.width * sc);
            cv.height = Math.round(bmp.height * sc);
            var cx = cv.getContext('2d');
            cx.fillStyle = '#fff'; // PNG transparan jangan jadi hitam
            cx.fillRect(0, 0, cv.width, cv.height);
            cx.drawImage(bmp, 0, 0, cv.width, cv.height);
            var blob = await new Promise(function (r) { cv.toBlob(r, 'image/jpeg', quality || 0.85); });
            if (blob && blob.size < file.size) return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
        } catch (e) { /* biarkan file asli; server yang memadatkan */ }
        return file;
    }

    window.FormUX = { init: init, shrinkImage: shrinkImage };
    init(document);
})();
