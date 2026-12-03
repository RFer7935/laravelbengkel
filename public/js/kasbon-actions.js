/**
 * K96c: aksi kasbon bersama untuk cashier/attendance dan admin/employee.
 * KasbonActions.statusBadge(k)            -> HTML badge status
 * KasbonActions.buttons(k)                -> HTML tombol Ubah/Lunas/Hapus sesuai status + peran
 * KasbonActions.edit(k, done) / .lunas(k, done) / .remove(k, done)  -> dialog + panggil API, lalu done()
 * Aturan server tetap yang utama; tombol hanya disembunyikan bila pasti ditolak.
 */
(function () {
    const isAdmin = () => (window.BengkelPro && window.BengkelPro.role) === 'super_admin';
    const esc = v => String(v ?? '').replace(/[<>&"]/g, c => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;' }[c]));
    const rp = v => 'Rp ' + Math.round(parseFloat(v) || 0).toLocaleString('id-ID');
    const hdr = () => ({
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
    });
    const todayJakarta = () => new Date(Date.now() + 7 * 3600 * 1000).toISOString().slice(0, 10);
    const toast = m => (typeof showToast === 'function' ? showToast(m) : alert(m));

    const BADGE = {
        pending:  ['Menunggu Persetujuan', 'bg-amber-50 text-amber-700 border-amber-100'],
        approved: ['Disetujui (belum dipotong)', 'bg-sky-50 text-sky-700 border-sky-100'],
        paid:     ['Dipotong Gaji', 'bg-emerald-50 text-emerald-700 border-emerald-100'],
        lunas:    ['Lunas', 'bg-emerald-50 text-emerald-700 border-emerald-100'],
        rejected: ['Ditolak', 'bg-rose-50 text-rose-700 border-rose-100'],
    };

    async function call(method, url, body) {
        const res = await fetch(url, { method, headers: hdr(), body: body ? JSON.stringify(body) : undefined });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            const first = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(first || data.message || 'Gagal');
        }
        return data;
    }

    const KasbonActions = {
        statusBadge(k) {
            const [label, cls] = BADGE[k.status] || [k.status, 'bg-slate-50 text-slate-600 border-slate-100'];
            const extra = k.status === 'lunas' && k.repaid_at ? ` ${esc(String(k.repaid_at).slice(0, 10))}` : '';
            return `<span class="inline-flex items-center px-2.5 py-1 rounded-full border text-[10px] font-extrabold uppercase tracking-wide ${cls}">${label}${extra}</span>`;
        },

        buttons(k) {
            const b = (fn, label, cls) =>
                `<button type="button" onclick="KasbonActions.${fn}(${k.id})" class="px-2.5 py-1 max-sm:py-2 rounded-lg text-xs font-semibold cursor-pointer ${cls}">${label}</button>`;
            const out = [];
            // Ubah: catatan boleh untuk semua status oleh kasir; nominal hanya Super Admin (pending/approved).
            if (k.status !== 'rejected') out.push(b('edit', 'Ubah', 'bg-slate-100 text-slate-700 hover:bg-slate-200'));
            if (k.status === 'approved' && isAdmin()) out.push(b('lunas', 'Lunas', 'bg-emerald-100 text-emerald-700 hover:bg-emerald-200'));
            if (['pending', 'rejected'].includes(k.status) || (k.status === 'approved' && isAdmin())) {
                out.push(b('remove', 'Hapus', 'bg-rose-100 text-rose-700 hover:bg-rose-200'));
            }
            return `<div class="flex flex-wrap gap-1.5 justify-end">${out.join('')}</div>`;
        },

        _cache: {},
        register(list) { (list || []).forEach(k => { this._cache[k.id] = k; }); },

        async edit(id, done) {
            const k = this._cache[id];
            if (!k) return;
            const canAmount = isAdmin() && ['pending', 'approved'].includes(k.status);
            const r = await Swal.fire({
                title: 'Ubah Kasbon',
                html: `<div class="text-left space-y-3 text-sm">
                    <div class="text-xs text-slate-500">${esc(k.employee?.name || '')}</div>
                    ${canAmount ? `<label class="block text-[10px] font-bold text-slate-500 uppercase">Jumlah (Rp)</label>
                    <input id="kb-amount" data-rupiah type="text" inputmode="numeric" value="${esc(Math.round(k.amount))}" class="w-full px-3 py-2 border border-slate-200 rounded-xl">` :
                    '<p class="text-xs text-slate-400">Nominal hanya bisa diubah Super Admin selama kasbon belum dipotong gaji atau lunas.</p>'}
                    <label class="block text-[10px] font-bold text-slate-500 uppercase">Catatan</label>
                    <textarea id="kb-reason" rows="2" class="w-full px-3 py-2 border border-slate-200 rounded-xl">${esc(k.reason || '')}</textarea>
                </div>`,
                showCancelButton: true, confirmButtonText: 'Simpan', cancelButtonText: 'Batal', confirmButtonColor: '#10b981',
                preConfirm: () => {
                    const body = { reason: document.getElementById('kb-reason').value.trim() };
                    if (canAmount) {
                        body.amount = parseInt(document.getElementById('kb-amount').value.replace(/[^\d]/g, ''), 10) || 0;
                        if (body.amount < 1000) { Swal.showValidationMessage('Jumlah minimal Rp 1.000'); return false; }
                    }
                    return body;
                },
            });
            if (!r.isConfirmed) return;
            try {
                await call('PUT', `/api/kasbons/${id}`, r.value);
                toast('Kasbon diperbarui.');
                (done || this.onChange)?.();
            } catch (e) { toast('Gagal mengubah kasbon: ' + e.message); }
        },

        async remove(id, done) {
            const k = this._cache[id];
            if (!k) return;
            const note = k.status === 'approved' ? ' Jurnal kasbon akan dibalik otomatis.' : '';
            if (!await SwalConfirm('Hapus Kasbon?', `Kasbon ${k.employee?.name || ''} ${rp(k.amount)} akan dihapus.${note}`, 'warning', 'Ya, Hapus', true)) return;
            try {
                await call('DELETE', `/api/kasbons/${id}`);
                toast('Kasbon dihapus.');
                (done || this.onChange)?.();
            } catch (e) { toast('Gagal menghapus kasbon: ' + e.message); }
        },

        async lunas(id, done) {
            const k = this._cache[id];
            if (!k) return;
            let accounts = [];
            try {
                const d = await call('GET', '/api/accounting/accounts/all');
                accounts = (d.accounts || []).filter(a => a.is_cash_bank && a.node_type === 'detail' && a.is_active !== false && !a.entity_id);
            } catch (e) { /* daftar akun gagal: dialog tetap bisa pakai Kas Kecil */ }
            if (!accounts.length) accounts = [{ code: '1-1110', name: 'KAS KECIL' }];
            const r = await Swal.fire({
                title: 'Kasbon Lunas?',
                html: `<div class="text-left space-y-3 text-sm">
                    <div class="text-xs text-slate-500">${esc(k.employee?.name || '')} - ${rp(k.amount)}. Kasbon lunas tidak ikut dipotong dari gaji berikutnya.</div>
                    <label class="block text-[10px] font-bold text-slate-500 uppercase">Tanggal Pelunasan</label>
                    <input id="kb-date" type="date" value="${todayJakarta()}" max="${todayJakarta()}" class="w-full px-3 py-2 border border-slate-200 rounded-xl">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase">Uang Diterima di</label>
                    <select id="kb-acc" class="w-full px-3 py-2 border border-slate-200 rounded-xl">
                        ${accounts.map(a => `<option value="${esc(a.code)}">${esc(a.code)} ${esc(a.name)}</option>`).join('')}
                    </select>
                </div>`,
                showCancelButton: true, confirmButtonText: 'Ya, Lunas', cancelButtonText: 'Batal', confirmButtonColor: '#10b981',
                preConfirm: () => {
                    const paid_date = document.getElementById('kb-date').value;
                    if (!paid_date) { Swal.showValidationMessage('Tanggal wajib diisi'); return false; }
                    return { paid_date, account_code: document.getElementById('kb-acc').value };
                },
            });
            if (!r.isConfirmed) return;
            try {
                await call('POST', `/api/kasbons/${id}/lunas`, r.value);
                toast('Kasbon dilunasi.');
                (done || this.onChange)?.();
            } catch (e) { toast('Gagal melunasi kasbon: ' + e.message); }
        },
    };

    window.KasbonActions = KasbonActions;
})();
