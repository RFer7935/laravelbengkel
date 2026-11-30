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
    // F-04: Central fetch wrapper — add Accept: application/json for same-origin requests
    // that don't already carry an Accept header. This prevents Laravel from returning
    // 302 + HTML on validation failures (which causes "Unexpected token '<'" parse errors).
    // Does NOT touch cross-origin requests, does NOT override existing Accept.
    // Never sets Content-Type (browser sets multipart for FormData automatically).
    (function() {
        const originalFetch = window.fetch;
        window.fetch = function(input, init) {
            const url = typeof input === 'string' ? input : (input instanceof Request ? input.url : '');
            // Same-origin: relative URLs OR absolute URLs on same origin
            const sameOrigin = url && (
                !/^https?:\/\//i.test(url) ||
                (window.location.origin && url.startsWith(window.location.origin))
            );

            if (sameOrigin) {
                init = init || {};
                const headers = init.headers;

                if (headers instanceof Headers) {
                    if (!headers.has('Accept')) {
                        headers.set('Accept', 'application/json');
                    }
                } else if (headers && typeof headers === 'object') {
                    const hasAccept = Object.keys(headers).some(k => k.toLowerCase() === 'accept');
                    if (!hasAccept) {
                        init.headers = Object.assign({}, headers, { 'Accept': 'application/json' });
                    }
                } else {
                    init.headers = { 'Accept': 'application/json' };
                }
            }

            return originalFetch(input, init);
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
