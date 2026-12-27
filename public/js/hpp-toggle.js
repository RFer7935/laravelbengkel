// K178: Masking Harga Modal (eye toggle) + verifikasi password admin untuk role gudang & kasir.
(function () {
    const EYE_OPEN_SVG = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>';
    const EYE_OFF_SVG = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>';

    const esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const rp = v => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(v) || 0));

    function state() {
        return window.BengkelPro || {};
    }

    function isProtected() {
        return Boolean(state().hppCanUnlock);
    }

    function isUnlocked() {
        if (!isProtected()) return true;
        return Boolean(state().hppUnlocked);
    }

    function formatValue(val, opts) {
        if (val === null || val === undefined || val === '') return '-';
        if (typeof val === 'number' || !Number.isNaN(Number(val))) {
            return opts && opts.plainNumber
                ? new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0))
                : rp(val);
        }
        return esc(val);
    }

    function toggleBtnHtml(unlocked, compact) {
        const cls = compact
            ? 'inline-flex items-center justify-center p-0.5 rounded text-slate-400 hover:text-emerald-700 hover:bg-emerald-50 focus:outline-none focus:ring-1 focus:ring-emerald-600 cursor-pointer transition-colors align-middle'
            : 'inline-flex items-center justify-center p-1 rounded-md text-slate-400 hover:text-emerald-700 hover:bg-emerald-50 focus:outline-none focus:ring-1 focus:ring-emerald-600 cursor-pointer transition-colors align-middle';
        const action = unlocked ? 'window.HppAccess.lock()' : 'window.HppAccess.promptUnlock()';
        const label = unlocked ? 'Sembunyikan Harga Modal' : 'Lihat Harga Modal';
        const title = unlocked ? 'Sembunyikan Harga Modal' : 'Masukkan password admin untuk melihat Harga Modal';
        const icon = unlocked ? EYE_OFF_SVG : EYE_OPEN_SVG;
        return `<button type="button" onclick="event.stopPropagation();${action}" onkeydown="if(event.key!=='Escape')event.stopPropagation()" class="${cls}" aria-label="${label}" title="${title}">${icon}</button>`;
    }

    function renderCell(val, opts) {
        const compact = Boolean(opts && opts.compact);
        if (!isProtected()) {
            return formatValue(val, opts);
        }
        if (opts && opts.locked === true) {
            if (window.BengkelPro) window.BengkelPro.hppUnlocked = false;
            return `<span class="inline-flex items-center gap-1 whitespace-nowrap"><span class="font-mono tracking-wider text-slate-400 select-none">••••••</span>${toggleBtnHtml(false, compact)}</span>`;
        }
        if (!isUnlocked()) {
            return `<span class="inline-flex items-center gap-1 whitespace-nowrap"><span class="font-mono tracking-wider text-slate-400 select-none">••••••</span>${toggleBtnHtml(false, compact)}</span>`;
        }
        return `<span class="inline-flex items-center gap-1 whitespace-nowrap"><span>${formatValue(val, opts)}</span>${toggleBtnHtml(true, compact)}</span>`;
    }

    // K204: Harga Modal Faktur ikut buka-tutup Harga Modal yang sama (satu mata untuk dua angka); tersembunyi = titik-titik tanpa tombol sendiri.
    // Angka bisa diklik -> popup riwayat + perhitungan (openModalFaktur milik halaman pemanggil). K224: kosong (null) = "-" yang tetap bisa diklik, karena faktur yang stoknya habis masih ada di riwayat.
    function renderFaktur(val, opts) {
        const protectedUser = isProtected();
        if (protectedUser && ((opts && opts.locked === true) || !isUnlocked())) {
            return '<span class="font-mono tracking-wider text-slate-400 select-none">••••••</span>';
        }
        const empty = val === null || val === undefined || val === '';
        const text = empty ? '-' : 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(val) || 0);
        const id = Number(opts && opts.productId);
        if (!id) return empty ? '<span title="Belum ada faktur pembelian dengan stok tersisa">-</span>' : esc(text);
        // "-" hanya selebar beberapa piksel: bidang sentuh diperlebar ke samping dan bawah saja (di atasnya ada tombol mata Harga Modal), margin negatif menjaga tinggi baris.
        const extra = empty ? ' style="padding:0 10px 8px;margin:0 -10px -8px" aria-label="Lihat riwayat faktur"' : '';
        return `<button type="button" onclick="event.stopPropagation();window.openModalFaktur&&window.openModalFaktur(${id})" onkeydown="if(event.key!=='Escape')event.stopPropagation()" class="font-bold text-emerald-700 underline decoration-dotted underline-offset-2 hover:text-emerald-900 cursor-pointer whitespace-nowrap" title="${empty ? 'Lihat riwayat faktur' : 'Lihat asal angka ini'}"${extra}>${esc(text)}</button>`;
    }

    async function promptUnlock() {
        if (!isProtected()) return true;
        if (typeof Swal === 'undefined') return false;

        const result = await Swal.fire({
            title: 'Lihat Harga Modal',
            text: 'Masukkan password akun Admin untuk menampilkan Harga Modal.',
            input: 'password',
            inputPlaceholder: 'Password akun Admin',
            inputAttributes: {
                autocapitalize: 'off',
                autocomplete: 'current-password',
            },
            showCancelButton: true,
            confirmButtonText: 'Tampilkan',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#12A26A',
            cancelButtonColor: '#64748b',
            showLoaderOnConfirm: true,
            didOpen: (popup) => {
                const container = popup && popup.closest('.swal2-container');
                if (container) container.style.zIndex = '10050';
            },
            preConfirm: async (password) => {
                if (!password || !String(password).trim()) {
                    Swal.showValidationMessage('Password admin wajib diisi.');
                    return false;
                }
                try {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || state().csrfToken || '';
                    const res = await fetch('/api/hpp/unlock', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify({ password: String(password) }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        Swal.showValidationMessage(data.message || 'Password admin tidak sesuai.');
                        return false;
                    }
                    return data;
                } catch (err) {
                    Swal.showValidationMessage('Gagal memeriksa password admin.');
                    return false;
                }
            },
            allowOutsideClick: () => !Swal.isLoading(),
        });

        if (!result.isConfirmed) return false;
        if (!window.BengkelPro) window.BengkelPro = {};
        window.BengkelPro.hppUnlocked = true;
        window.dispatchEvent(new CustomEvent('hpp:changed', { detail: { unlocked: true } }));
        if (typeof showToast === 'function') showToast('Harga Modal ditampilkan sementara.', 'success');
        return true;
    }

    async function lock() {
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || state().csrfToken || '';
            await fetch('/api/hpp/lock', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
            });
        } catch (err) {
            /* tetap sembunyikan di client */
        }
        if (!window.BengkelPro) window.BengkelPro = {};
        window.BengkelPro.hppUnlocked = false;
        window.dispatchEvent(new CustomEvent('hpp:changed', { detail: { unlocked: false } }));
        if (typeof showToast === 'function') showToast('Harga Modal disembunyikan.');
    }

    window.HppAccess = {
        isProtected,
        isUnlocked,
        renderCell,
        renderFaktur,
        promptUnlock,
        lock,
        icons: { open: EYE_OPEN_SVG, off: EYE_OFF_SVG },
    };
})();
