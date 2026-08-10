<!-- Floating Broadcast Announcement Banner (Revisi #11) -->
<div id="announcement-banner-wrapper" class="hidden w-full bg-gradient-to-r from-amber-500 via-orange-500 to-amber-600 text-white shadow-md transition-all relative z-40">
    <div class="max-w-7xl mx-auto px-4 py-2.5 sm:px-6 lg:px-8 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0 flex-1">
            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-white/20 shrink-0">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-white">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.34 15.84c-.688-.06-1.38-.09-2.072-.09M7.5 10.5h.008v.008H7.5V10.5Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM12 10.5h.008v.008H12V10.5Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm3.75 0h.008v.008h-.008V10.5Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0ZM19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                </svg>
            </span>
            <div class="min-w-0 flex-1 text-xs sm:text-sm font-medium leading-tight">
                <strong id="announcement-title" class="font-bold underline mr-1">PENGUMUMAN:</strong>
                <span id="announcement-content">...</span>
            </div>
        </div>
        <button onclick="dismissAnnouncementBanner()" class="p-1 rounded-lg hover:bg-white/20 text-white/80 hover:text-white transition-colors cursor-pointer shrink-0" title="Tutup pengumuman">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
        </button>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', async () => {
        try {
            const res = await fetch('/api/announcements/active', {
                headers: { 'Accept': 'application/json' }
            });
            if (res.ok) {
                const items = await res.json();
                if (items && items.length > 0) {
                    const latest = items[0];
                    const dismissedId = sessionStorage.getItem('dismissed_announcement_id');
                    if (dismissedId != latest.id) {
                        document.getElementById('announcement-title').innerText = latest.title + ':';
                        document.getElementById('announcement-content').innerText = latest.content;
                        document.getElementById('announcement-banner-wrapper').dataset.id = latest.id;
                        document.getElementById('announcement-banner-wrapper').classList.remove('hidden');
                    }
                }
            }
        } catch(e) {}
    });

    function dismissAnnouncementBanner() {
        const wrapper = document.getElementById('announcement-banner-wrapper');
        if (wrapper) {
            wrapper.classList.add('hidden');
            if (wrapper.dataset.id) {
                sessionStorage.setItem('dismissed_announcement_id', wrapper.dataset.id);
            }
        }
    }
</script>
