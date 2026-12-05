/* K101b: urutan jabatan bersama (Daftar Staf + Daftar Kehadiran). Jabatan di luar daftar menyusul, urut abjad. */
window.EmployeeSort = (function () {
    const ORDER = ['Kasir', 'Staf Gudang', 'Mekanik Utama', 'Mekanik Biasa', 'Asisten Mekanik'];
    const rank = p => { const i = ORDER.indexOf((p || '').trim()); return i < 0 ? ORDER.length : i; };
    const text = (a, b) => String(a || '').localeCompare(String(b || ''), 'id', { sensitivity: 'base', numeric: true });
    // Jabatan dulu (urutan di atas), lalu nama.
    const byPosition = (a, b) => rank(a.position) - rank(b.position) || text(a.position, b.position) || text(a.name, b.name);
    return { ORDER, rank, text, byPosition };
})();
