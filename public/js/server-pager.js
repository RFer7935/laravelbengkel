/*
 * ServerPager (K99b) — bilah halaman untuk daftar yang dipaginasi di SERVER (pola sama dengan Master Data > Produk).
 *
 *   const pager = ServerPager.mount(document.getElementById('x-pager'), n => { page = n; load(); });
 *   pager.update({ current_page, last_page, from, to, total }, 'produk');   // dari JSON paginator Laravel
 *
 * Elemen wadah diberi kelas hidden bila tidak ada data. Tidak menyentuh tabel; halaman yang memakainya
 * harus mencabut atribut `data-paginate` dari tabelnya (paginasi klien ganda tidak diperlukan).
 */
(function () {
    'use strict';
    if (window.ServerPager) return;

    const BTN = 'min-w-[2rem] h-8 px-2.5 rounded-lg border text-xs font-bold whitespace-nowrap ';
    const IDLE = 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 cursor-pointer';
    const OFF = 'border-slate-200 bg-white text-slate-300 cursor-not-allowed';

    window.ServerPager = {
        mount(el, go) {
            if (!el) return { update() {} };
            el.addEventListener('click', e => {
                const b = e.target.closest('[data-sp-page]');
                if (b && !b.disabled) go(parseInt(b.dataset.spPage, 10));
            });
            el.addEventListener('keydown', e => {
                if (e.key !== 'Enter' || !e.target.matches('[data-sp-goto]')) return;
                const max = parseInt(e.target.max, 10) || 1;
                const n = Math.min(max, Math.max(1, parseInt(e.target.value, 10) || 1));
                go(n);
            });
            return {
                update(meta, noun) {
                    if (!meta || !meta.total) { el.classList.add('hidden'); el.innerHTML = ''; return; }
                    const cur = meta.current_page, last = meta.last_page;
                    el.classList.remove('hidden');
                    el.innerHTML =
                        '<span>Menampilkan <b class="text-slate-700">' + meta.from + '–' + meta.to + '</b> dari <b class="text-slate-700">' + meta.total + '</b> ' + (noun || 'data') + '</span>' +
                        '<div class="flex flex-wrap items-center gap-1.5">' +
                        '<button type="button" ' + (cur <= 1 ? 'disabled' : 'data-sp-page="' + (cur - 1) + '"') + ' class="' + BTN + (cur <= 1 ? OFF : IDLE) + '">Sebelumnya</button>' +
                        '<label class="flex items-center gap-1 px-1 whitespace-nowrap">ke halaman <input type="number" data-sp-goto min="1" max="' + last + '" value="' + cur + '" class="w-16 h-8 px-1.5 rounded-lg border border-slate-200 text-xs text-center"></label>' +
                        '<span class="px-2 whitespace-nowrap">Halaman <b class="text-slate-700">' + cur + '</b> / ' + last + '</span>' +
                        '<button type="button" ' + (cur >= last ? 'disabled' : 'data-sp-page="' + (cur + 1) + '"') + ' class="' + BTN + (cur >= last ? OFF : IDLE) + '">Berikutnya</button></div>';
                },
            };
        },
    };
})();
