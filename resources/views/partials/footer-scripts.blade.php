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
            confirmButtonColor: danger ? '#d33' : '#13B077',
            cancelButtonColor: '#6b7280',
            confirmButtonText: confirmText,
            cancelButtonText: 'Batal',
        }).then((result) => result.isConfirmed);
    };

    window.SwalToast = function(icon, title) {
        const Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true,
        });
        return Toast.fire({ icon, title });
    };

    window.SwalError = function(title, text) {
        return Swal.fire({
            icon: 'error',
            title: title,
            text: text || '',
            confirmButtonColor: '#13B077',
        });
    };

    window.SwalSuccess = async function(title, text) {
        await Swal.fire({
            icon: 'success',
            title: title,
            text: text || '',
            confirmButtonColor: '#13B077',
            timer: 2000,
            showConfirmButton: false,
        });
    };
</script>

<!-- Profile & Avatar Synchronization -->
<script>
    document.addEventListener("DOMContentLoaded", () => {
        // Profile dynamic sync
        const currentUser = window.BengkelPro ? {
            name: window.BengkelPro.user.name,
            username: window.BengkelPro.user.username,
            role: window.BengkelPro.role === 'super_admin' ? 'admin' : window.BengkelPro.role
        } : JSON.parse(localStorage.getItem("bengkel_current_user") || '{"name":"Budi Santoso","role":"admin"}');
        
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

        // Sync avatar images
        const avatarImg = document.querySelector("aside img");
        const topbarImg = document.querySelector("header img");
        const avatars = {
            admin: "https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?auto=format&fit=crop&w=100&q=80",
            kasir: "https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?auto=format&fit=crop&w=100&q=80",
            gudang: "https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?auto=format&fit=crop&w=100&q=80"
        };
        const userAvatar = avatars[currentUser.role] || avatars.admin;
        if (avatarImg) avatarImg.src = userAvatar;
        if (topbarImg) topbarImg.src = userAvatar;

        // Update header date text dynamically
        const dateTexts = document.querySelectorAll(".header-date-text");
        if (dateTexts.length > 0) {
            const now = new Date();
            const dateStr = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
            const shortDateStr = now.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
            dateTexts.forEach(el => {
                if (el.textContent.includes("|")) {
                    el.textContent = `${shortDateStr} | ${now.toTimeString().substring(0, 5)} WIB`;
                } else {
                    el.textContent = dateStr;
                }
            });
        }
    });
</script>
