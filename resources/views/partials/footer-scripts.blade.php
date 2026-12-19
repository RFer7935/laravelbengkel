<!-- Swal Helper -->
<script>
    const Swal = window.Swal.mixin({
        heightAuto: false,
        scrollbarPadding: false,
    });

    window.SwalConfirm = function(title, text, icon = 'warning', confirmText = 'Ya, Lanjutkan', danger = false) {
        return Swal.fire({
            title: title,
            text: text || '',
            icon: icon,
            showCancelButton: true,
            confirmButtonColor: danger ? '#ef4444' : '#10b981',
            cancelButtonColor: '#6b7280',
            confirmButtonText: confirmText,
            cancelButtonText: 'Batal',
            customClass: {
                popup: 'rounded-3xl p-6 shadow-2xl font-sans',
                confirmButton: 'px-5 py-2.5 rounded-xl font-bold text-xs cursor-pointer',
                cancelButton: 'px-5 py-2.5 rounded-xl font-bold text-xs cursor-pointer'
            }
        }).then((result) => result.isConfirmed);
    };

    // HP portrait: bawah (tidak menutup header). HP landscape: atas-tengah. Desktop: kanan-bawah (atas-tengah menutup tab order).
    window.toastPosition = function() {
        const landscapePhone = window.matchMedia('(orientation: landscape) and (max-height: 500px)').matches;
        if (landscapePhone) return 'top';
        return window.innerWidth < 1024 ? 'bottom' : 'bottom-end';
    };

    window.SwalToast = function(param1, param2) {
        let icon = 'info';
        let title = '';
        const validIcons = ['success', 'error', 'warning', 'info', 'question'];
        
        if (validIcons.includes(param1)) {
            icon = param1;
            title = param2 || '';
        } else if (validIcons.includes(param2)) {
            icon = param2;
            title = param1 || '';
        } else {
            title = param1 || param2 || '';
            const lower = String(title).toLowerCase();
            if (lower.includes('gagal') || lower.includes('error') || lower.includes('salah') || lower.includes('tidak') || lower.includes('melebihi') || lower.includes('habis') || lower.includes('kosong')) {
                icon = 'error';
            } else if (lower.includes('berhasil') || lower.includes('sukses') || lower.includes('disimpan') || lower.includes('diperbarui') || lower.includes('ditambahkan') || lower.includes('dihapus') || lower.includes('dibersihkan')) {
                icon = 'success';
            } else if (lower.includes('harap') || lower.includes('wajib') || lower.includes('pilih') || lower.includes('minimal') || lower.includes('maksimal') || lower.includes('perhatian') || lower.includes('kurang')) {
                icon = 'warning';
            } else {
                icon = 'info';
            }
        }

        const Toast = Swal.mixin({
            toast: true,
            position: window.toastPosition(),
            showConfirmButton: false,
            timer: 2200,
            timerProgressBar: true,
            customClass: {
                popup: 'rounded-2xl shadow-xl font-sans text-xs'
            }
        });
        return Toast.fire({ icon, title });
    };

    window.showToast = function(msg, type) {
        return window.SwalToast(type || msg, type ? msg : undefined);
    };

    window.SwalError = function(title, text) {
        return Swal.fire({
            icon: 'error',
            title: title,
            text: text || '',
            confirmButtonColor: '#10b981',
            customClass: {
                popup: 'rounded-3xl p-6 shadow-2xl font-sans'
            }
        });
    };

    window.SwalSuccess = async function(title, text) {
        await Swal.fire({
            icon: 'success',
            title: title,
            text: text || '',
            confirmButtonColor: '#10b981',
            timer: 2000,
            showConfirmButton: false,
            customClass: {
                popup: 'rounded-3xl p-6 shadow-2xl font-sans'
            }
        });
    };
</script>

<script>
    // Pembungkus fetch pusat untuk permintaan same-origin:
    // - F-04: tambah Accept: application/json bila belum ada (cegah 302 + HTML saat validasi gagal).
    // - K101c: kirim X-CSRF-TOKEN (dari <meta name="csrf-token">) pada POST/PUT/PATCH/DELETE bila belum ada,
    //   supaya halaman yang lupa menyertakannya (mis. Bayar Piutang) tidak kena "CSRF token mismatch".
    // - K101c: bila tetap 419 (sesi/token kedaluwarsa), ambil token baru lalu minta pengguna menekan tombol sekali lagi.
    //   TIDAK mengulang otomatis: pembayaran/transaksi tidak boleh terkirim dua kali.
    // Tidak menyentuh permintaan lintas-origin; Content-Type tidak diatur (FormData otomatis multipart).
    (function() {
        const originalFetch = window.fetch;
        const csrfMeta = () => document.querySelector('meta[name="csrf-token"]');
        window.fetch = function(input, init) {
            const url = typeof input === 'string' ? input : (input instanceof Request ? input.url : '');
            // Same-origin: relative URLs OR absolute URLs on same origin
            const sameOrigin = url && (
                !/^https?:\/\//i.test(url) ||
                (window.location.origin && url.startsWith(window.location.origin))
            );
            let mutating = false;

            if (sameOrigin) {
                init = init || {};
                const method = String(init.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
                mutating = !['GET', 'HEAD', 'OPTIONS'].includes(method);
                const extra = {};
                const names = (h) => h instanceof Headers ? Array.from(h.keys()) : Object.keys(h || {});
                const has = (n) => names(init.headers).some(k => k.toLowerCase() === n);

                if (!has('accept')) extra['Accept'] = 'application/json';
                if (mutating && !has('x-csrf-token') && csrfMeta()) extra['X-CSRF-TOKEN'] = csrfMeta().content;

                if (init.headers instanceof Headers) {
                    Object.keys(extra).forEach(k => init.headers.set(k, extra[k]));
                } else if (Object.keys(extra).length) {
                    init.headers = Object.assign({}, init.headers || {}, extra);
                }
            }

            const p = originalFetch(input, init);
            if (!mutating) return p;
            return p.then(async (res) => {
                if (res.status !== 419) return res;
                let message = 'Sesi berakhir. Muat ulang halaman lalu masuk lagi.';
                try {
                    const t = await originalFetch('/csrf-token', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                    const j = t.ok ? await t.json() : null;
                    if (j && j.token) {
                        if (csrfMeta()) csrfMeta().content = j.token;
                        if (window.BengkelPro) window.BengkelPro.csrfToken = j.token;
                        message = 'Sesi diperbarui. Silakan tekan tombolnya sekali lagi.';
                    }
                } catch (e) { /* tetap pakai pesan sesi berakhir */ }
                return new Response(JSON.stringify({ success: false, message: message }), {
                    status: 419, headers: { 'Content-Type': 'application/json' }
                });
            });
        };
    })();
</script>

<!-- Profile & Avatar Synchronization -->
<script>
    document.addEventListener("DOMContentLoaded", () => {
        // Profile dynamic sync
        const currentUser = window.BengkelPro ? {
            name: window.BengkelPro.user.name,
            username: window.BengkelPro.user.username,
            role: window.BengkelPro.role === 'super_admin' ? 'admin' : window.BengkelPro.role
        } : JSON.parse(localStorage.getItem("bengkel_current_user") || '{"name":"-","role":""}');
        
        // Sidebar footer update
        const footerName = document.querySelector("aside h4");
        const footerRole = document.querySelector("aside span.text-emerald-100\\/70") || document.querySelector("aside .text-left span");
        if (footerName) footerName.textContent = currentUser.name || currentUser.username;
        if (footerRole) {
            const roleNames = {
                admin: "Super Admin / Owner",
                kasir: "Kasir / Frontdesk",
                gudang: "Staf Gudang"
            };
            footerRole.textContent = roleNames[currentUser.role] || currentUser.role;
        }

        // Avatar handled via initials circle in Blade; no <img> sync needed.
    });
</script>

<!-- Paginasi tabel bersama: tabel bertanda data-paginate (public/js/table-pagination.js) -->
<script src="{{ asset('js/table-pagination.js') }}?v={{ filemtime(public_path('js/table-pagination.js')) }}"></script>
<script src="{{ asset('js/hpp-toggle.js') }}?v={{ filemtime(public_path('js/hpp-toggle.js')) }}"></script>
