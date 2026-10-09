/*
 * TablePager — paginasi sisi klien untuk tabel bertanda `data-paginate`.
 *
 * Pakai:  <table data-paginate> ... </table>              (default 25 baris)
 *         <table data-paginate data-page-size="10">        (ukuran awal lain)
 * Baris yang disembunyikan filter halaman (atribut hidden, kelas `hidden`,
 * atau style display:none) tidak dihitung. Baris rincian yang harus ikut
 * baris di atasnya diberi `data-tp-follow`. Baris yang tidak boleh ikut
 * dipaginasi (mis. baris total) diberi `data-tp-ignore`.
 * Tabel yang di-render ulang oleh JS halaman otomatis dipaginasi ulang;
 * jumlah/isi baris berubah (pencarian, filter) -> kembali ke halaman 1.
 */
(function () {
    'use strict';
    if (window.TablePager) return;

    const SIZES = [10, 25, 50, 100];
    const DEFAULT_SIZE = 25;

    const style = document.createElement('style');
    style.textContent = [
        '.tp-hide{display:none!important}',
        '.tp-bar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;padding:.75rem;font-size:.75rem;color:#64748b}',
        '.tp-bar[hidden]{display:none}',
        '.tp-info,.tp-nav{display:flex;flex-wrap:wrap;align-items:center;gap:.375rem}',
        '.tp-info b{color:#334155}',
        '.tp-size{height:2rem;border:1px solid #e2e8f0;border-radius:.5rem;background:#fff;padding:0 .4rem;font-size:.75rem}',
        '.tp-btn{min-width:2rem;height:2rem;padding:0 .55rem;border:1px solid #e2e8f0;border-radius:.5rem;background:#fff;color:#475569;font-weight:700;font-size:.75rem;cursor:pointer}',
        '.tp-btn:hover:not(:disabled){background:#f8fafc}',
        '.tp-btn:disabled{opacity:.4;cursor:not-allowed}',
        '.tp-btn.tp-active{background:#059669;border-color:#059669;color:#fff}',
    ].join('');
    document.head.appendChild(style);

    const isFiltered = tr => tr.hidden || tr.classList.contains('hidden') || tr.style.display === 'none';

    class Pager {
        constructor(table) {
            this.table = table;
            this.page = 1;
            const wanted = parseInt(table.dataset.pageSize || '', 10);
            this.size = wanted > 0 ? wanted : DEFAULT_SIZE;
            this.sig = null;
            this.bar = document.createElement('div');
            this.bar.className = 'tp-bar';
            const anchor = table.closest('.overflow-x-auto, .overflow-auto, .overflow-x-scroll') || table;
            const stale = anchor.nextElementSibling;
            if (stale && stale.classList.contains('tp-bar')) stale.remove();
            anchor.insertAdjacentElement('afterend', this.bar);
            this.bar.addEventListener('click', e => {
                const b = e.target.closest('[data-tp-page]');
                if (!b || b.disabled) return;
                this.page = parseInt(b.dataset.tpPage, 10);
                this.apply();
            });
            this.bar.addEventListener('change', e => {
                if (!e.target.matches('select[data-tp-size]')) return;
                this.size = parseInt(e.target.value, 10);
                this.page = 1;
                this.apply();
            });
            this.obs = new MutationObserver(() => this.schedule());
            this.observe();
            this.apply();
        }

        observe() {
            this.obs.observe(this.table, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class', 'hidden'] });
        }

        schedule() {
            cancelAnimationFrame(this.raf);
            this.raf = requestAnimationFrame(() => this.apply());
        }

        rows() {
            const out = [];
            for (const tb of this.table.tBodies) out.push(...tb.rows);
            return out;
        }

        apply() {
            this.obs.disconnect();
            try {
                const all = this.rows();
                all.forEach(tr => tr.classList.remove('tp-hide'));
                const counted = all.filter(tr => !tr.hasAttribute('data-tp-follow') && !tr.hasAttribute('data-tp-ignore') && !isFiltered(tr));
                const sig = counted.length + '|' + (counted[0] ? counted[0].textContent.trim().slice(0, 60) : '');
                if (this.sig !== null && sig !== this.sig) this.page = 1;
                this.sig = sig;

                const pages = Math.max(1, Math.ceil(counted.length / this.size));
                if (this.page > pages) this.page = pages;
                const start = (this.page - 1) * this.size;
                const end = start + this.size;
                const shown = new Set(counted.slice(start, end));

                let lastCountedShown = true;
                all.forEach(tr => {
                    if (tr.hasAttribute('data-tp-ignore')) return;
                    if (tr.hasAttribute('data-tp-follow')) {
                        if (!lastCountedShown) tr.classList.add('tp-hide');
                        return;
                    }
                    if (isFiltered(tr)) { lastCountedShown = false; return; }
                    lastCountedShown = shown.has(tr);
                    if (!lastCountedShown) tr.classList.add('tp-hide');
                });
                this.render(counted.length, pages, start);
            } finally {
                this.observe();
            }
        }

        render(total, pages, start) {
            if (total <= SIZES[0]) { this.bar.innerHTML = ''; this.bar.hidden = true; return; }
            this.bar.hidden = false;
            const from = start + 1;
            const to = Math.min(start + this.size, total);
            const btn = (p, label, disabled, active) =>
                `<button type="button" data-tp-page="${p}" ${disabled ? 'disabled' : ''} class="tp-btn${active ? ' tp-active' : ''}" ${active ? 'aria-current="page"' : ''}>${label}</button>`;
            const nums = [];
            const want = new Set([1, pages, this.page - 1, this.page, this.page + 1].filter(p => p >= 1 && p <= pages));
            let prev = 0;
            [...want].sort((a, b) => a - b).forEach(p => {
                if (p - prev > 1) nums.push('<span>…</span>');
                nums.push(btn(p, p, false, p === this.page));
                prev = p;
            });
            const opts = SIZES.map(s => `<option value="${s}" ${s === this.size ? 'selected' : ''}>${s}</option>`).join('');
            this.bar.innerHTML = `
                <div class="tp-info">
                    <span>Menampilkan <b>${from}–${to}</b> dari <b>${total}</b></span>
                    <label class="tp-info">Baris
                        <select data-tp-size class="tp-size" aria-label="Baris per halaman">${opts}</select>
                    </label>
                </div>
                <nav class="tp-nav" aria-label="Halaman tabel">
                    ${btn(this.page - 1, '‹ Sebelumnya', this.page <= 1, false)}
                    ${nums.join('')}
                    ${btn(this.page + 1, 'Berikutnya ›', this.page >= pages, false)}
                </nav>`;
        }
    }

    const attach = table => {
        if (!table || table.__tablePager) return table && table.__tablePager;
        table.__tablePager = new Pager(table);
        return table.__tablePager;
    };

    const scan = root => {
        if (!root || root.nodeType !== 1) return;
        if (root.matches('table[data-paginate]')) attach(root);
        root.querySelectorAll('table[data-paginate]').forEach(attach);
    };

    window.TablePager = {
        attach,
        refresh: table => table && table.__tablePager && table.__tablePager.apply(),
        goTo: (table, page) => { const p = attach(table); if (p) { p.page = page; p.apply(); } },
    };

    const start = () => {
        scan(document.body);
        new MutationObserver(muts => {
            for (const m of muts) {
                m.addedNodes.forEach(scan);
                m.removedNodes.forEach(n => {
                    if (n.nodeType !== 1) return;
                    const tables = n.matches('table') ? [n] : [...n.querySelectorAll('table')];
                    tables.forEach(t => { if (t.__tablePager && !t.isConnected) t.__tablePager.bar.remove(); });
                });
            }
        }).observe(document.body, { childList: true, subtree: true });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
