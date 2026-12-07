@include('partials.head', ['title' => 'Tutup Buku - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    @include('partials.sidebar-universal', ['active' => 'tutup-buku'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-admin')

        <div class="p-8 space-y-8">
            <div class="flex justify-between items-center flex-wrap gap-3">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Tutup Buku Akhir Tahun</h2>
                    <p class="text-slate-500 text-sm mt-1">Menutup pendapatan dan beban tahun terpilih ke Laba Ditahan, memindahkan omzet pemilik jadi Modal Awal tahun berikutnya, lalu mengunci tahun itu.</p>
                </div>
                <div>
                    <label for="f-year" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Tahun buku</label>
                    <input type="number" id="f-year" min="2000" max="2100" class="px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm w-32 focus:outline-none focus:border-emerald-600">
                </div>
            </div>

            <div id="status" class="hidden rounded-2xl px-5 py-4 text-sm font-semibold"></div>

            <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex items-center justify-between flex-wrap gap-3">
                    <h3 class="text-lg font-bold text-slate-800">Pratinjau per entitas</h3>
                    <div class="flex gap-3">
                        <button type="button" id="btn-close" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold rounded-xl transition-all">Tutup Buku</button>
                        <button type="button" id="btn-reopen" class="hidden px-5 py-2.5 bg-amber-500 hover:bg-amber-600 text-white text-sm font-bold rounded-xl transition-all">Buka Kembali Periode</button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-sm">
                        <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="text-left px-4 py-3">Entitas</th>
                                <th class="text-right px-4 py-3">Penjualan bersih (omzet)</th>
                                <th class="text-right px-4 py-3">HPP</th>
                                <th class="text-right px-4 py-3">Beban/pendapatan lain</th>
                                <th class="text-right px-4 py-3">Laba</th>
                                <th class="text-right px-4 py-3">Kas per 31 Des</th>
                                <th class="text-right px-4 py-3">Sudah dipindah</th>
                                <th class="text-right px-4 py-3" id="th-move">Pindah ke Modal Awal</th>
                            </tr>
                        </thead>
                        <tbody id="rows" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
                <p class="px-6 py-3 text-[11px] text-slate-400">Jumlah pindah awalnya sama dengan omzet bersih tiap pemilik dan boleh diubah. Kas pemilik berkurang sebesar jumlah itu, kas kantong Modal Awal tahun berikutnya bertambah (dibukukan 1 Januari). ENTITAS ABC ikut ditutup tetapi tidak memindahkan uang.</p>
            </div>

            <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100"><h3 class="text-lg font-bold text-slate-800">Riwayat tutup buku</h3></div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="text-left px-4 py-3">Tahun</th>
                                <th class="text-left px-4 py-3">Ditutup</th>
                                <th class="text-left px-4 py-3">Oleh</th>
                                <th class="text-left px-4 py-3">Dibuka kembali</th>
                                <th class="text-left px-4 py-3">Oleh</th>
                            </tr>
                        </thead>
                        <tbody id="history" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
        const csrf = document.querySelector('meta[name="csrf-token"]').content;
        const rp = n => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const hdr = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf };
        let current = null;

        function render(d) {
            current = d;
            const st = document.getElementById('status');
            st.classList.remove('hidden', 'bg-emerald-50', 'text-emerald-700', 'bg-slate-100', 'text-slate-600');
            if (d.closed) {
                st.classList.add('bg-emerald-50', 'text-emerald-700');
                st.innerText = 'Periode ' + d.year + ' sudah ditutup. Transaksi bertanggal ' + d.year + ' tidak bisa dibuat, diubah, atau dibatalkan.';
            } else {
                st.classList.add('bg-slate-100', 'text-slate-600');
                st.innerText = 'Periode ' + d.year + ' masih terbuka. Omzet yang dipindah menjadi ' + d.pool_name + '.';
            }
            document.getElementById('th-move').innerText = 'Pindah ke ' + d.pool_name;
            document.getElementById('btn-close').classList.toggle('hidden', d.closed);
            document.getElementById('btn-reopen').classList.toggle('hidden', !d.closed);
            document.getElementById('btn-close').innerText = 'Tutup Buku ' + d.year;
            document.getElementById('rows').innerHTML = d.rows.map(r => `
                <tr data-id="${r.entity_id}" data-cash="${r.cash}">
                    <td class="px-4 py-3 font-bold text-slate-800">${esc(r.name)}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${rp(r.omzet)}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${rp(r.hpp)}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${rp(r.lain)}</td>
                    <td class="px-4 py-3 text-right font-semibold ${r.laba < 0 ? 'text-rose-600' : 'text-slate-800'}">${rp(r.laba)}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${rp(r.cash)}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${r.is_owner ? rp(r.transferred) : '-'}</td>
                    <td class="px-4 py-3 text-right">${r.is_owner && !d.closed
                        ? `<input type="number" data-rupiah min="0" step="0.01" class="amt w-40 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm text-right" value="${r.default_transfer}">`
                        : '-'}</td>
                </tr>`).join('');
            document.getElementById('history').innerHTML = d.history.map(h => `
                <tr>
                    <td class="px-4 py-3 font-bold">${esc(h.year)}</td>
                    <td class="px-4 py-3">${esc(fmtTanggalJam(h.closed_at))}</td>
                    <td class="px-4 py-3">${esc(h.closed_by || '-')}</td>
                    <td class="px-4 py-3">${esc(fmtTanggalJam(h.reopened_at))}</td>
                    <td class="px-4 py-3">${esc(h.reopened_by || '-')}</td>
                </tr>`).join('') || '<tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada penutupan.</td></tr>';
        }

        async function load() {
            const year = document.getElementById('f-year').value;
            const res = await fetch('/api/tutup-buku?year=' + encodeURIComponent(year), { headers: hdr });
            if (!res.ok) { Swal.fire({ icon: 'error', title: 'Gagal memuat', text: 'Data tutup buku tidak bisa dimuat.' }); return; }
            render(await res.json());
        }

        function errText(body, fallback) {
            return body.errors ? Object.values(body.errors).flat().join('\n') : (body.message || fallback);
        }

        async function closeBook() {
            const amounts = {};
            let total = 0, short = [];
            document.querySelectorAll('#rows tr').forEach(tr => {
                const inp = tr.querySelector('.amt');
                if (!inp) return;
                const v = parseFloat(inp.value) || 0;
                amounts[tr.dataset.id] = v;
                total += v;
                if (v > Number(tr.dataset.cash) + 0.004) short.push(tr.children[0].innerText);
            });
            const warn = short.length ? '\nKas ' + short.join(', ') + ' kurang dari jumlah pindah, kasnya akan minus.' : '';
            const ok = await Swal.fire({
                icon: 'warning', title: 'Tutup buku ' + current.year + '?',
                text: 'Pendapatan dan beban ' + current.year + ' ditutup, ' + rp(total) + ' dipindah ke ' + current.pool_name + ', dan periode dikunci.' + warn,
                showCancelButton: true, confirmButtonText: 'Tutup Buku', cancelButtonText: 'Batal',
            });
            if (!ok.isConfirmed) return;
            const res = await fetch('/api/tutup-buku', { method: 'POST', headers: hdr, body: JSON.stringify({ year: current.year, amounts }) });
            const body = await res.json().catch(() => ({}));
            if (!res.ok) { Swal.fire({ icon: 'error', title: 'Tutup buku ditolak', text: errText(body, 'Tutup buku gagal.') }); return; }
            await Swal.fire({ icon: 'success', title: body.message, timer: 1600, showConfirmButton: false });
            render(body.preview);
        }

        async function reopen() {
            const ok = await Swal.fire({ icon: 'warning', title: 'Buka kembali periode ' + current.year + '?', text: 'Transaksi tahun itu bisa diubah lagi. Siapa dan kapan dicatat.', showCancelButton: true, confirmButtonText: 'Buka Kembali', cancelButtonText: 'Batal' });
            if (!ok.isConfirmed) return;
            const res = await fetch('/api/tutup-buku/reopen', { method: 'POST', headers: hdr, body: JSON.stringify({ year: current.year }) });
            const body = await res.json().catch(() => ({}));
            if (!res.ok) { Swal.fire({ icon: 'error', title: 'Gagal', text: errText(body, 'Tidak bisa membuka periode.') }); return; }
            render(body.preview);
        }

        document.getElementById('f-year').value = new Date().getFullYear() - 1;
        document.getElementById('f-year').addEventListener('change', load);
        document.getElementById('btn-close').addEventListener('click', closeBook);
        document.getElementById('btn-reopen').addEventListener('click', reopen);
        load();
    </script>
@include('partials.footer-scripts')
