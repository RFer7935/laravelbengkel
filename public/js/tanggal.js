/* ------------------------------------------------------------ tanggal (K106) - dimuat sinkron di <head> supaya skrip inline bisa langsung memakainya
 * Format tampilan tanggal di seluruh aplikasi: dd/mm/yyyy (dan dd/mm/yyyy HH:mm, 24 jam).
 * Hanya untuk TAMPILAN; nilai ke server/API tetap Y-m-d.
 *   fmtTanggal(v)     -> "07/12/2026"        v = "2026-12-07", "2026-12-07 10:30:00", ISO ber-zona, "07/12/2026 10:30", Date
 *   fmtTanggalJam(v)  -> "07/12/2026 10:30"  (tanpa jam di sumbernya -> hanya tanggal)
 * Kosong -> "-". String tak dikenal dikembalikan apa adanya. "YYYY-MM-DD" polos dibaca sebagai tanggal lokal (tanpa geser UTC).
 */
(function (root) {
    'use strict';
    function p2(n) { return (n < 10 ? '0' : '') + n; }
    function parts(v) {
        if (v instanceof Date) {
            return isNaN(v.getTime()) ? null
                : { y: v.getFullYear(), m: v.getMonth() + 1, d: v.getDate(), hh: v.getHours(), mm: v.getMinutes(), time: true };
        }
        var s = String(v).trim(), r;
        if ((r = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::\d{2}(?:\.\d+)?)?\s*(Z|[+-]\d{2}:?\d{2})?)?$/.exec(s))) {
            if (r[6]) return parts(new Date(s)); // ada zona waktu: ubah ke jam lokal
            return { y: +r[1], m: +r[2], d: +r[3], hh: r[4] == null ? 0 : +r[4], mm: r[5] == null ? 0 : +r[5], time: r[4] != null };
        }
        if ((r = /^(\d{2})\/(\d{2})\/(\d{4})(?:,?\s+(\d{2})[:.](\d{2}))?/.exec(s))) {
            return { y: +r[3], m: +r[2], d: +r[1], hh: r[4] == null ? 0 : +r[4], mm: r[5] == null ? 0 : +r[5], time: r[4] != null };
        }
        return null;
    }
    function fmt(v, withTime) {
        if (v == null || v === '') return '-';
        var t = parts(v);
        if (!t) return String(v);
        var out = p2(t.d) + '/' + p2(t.m) + '/' + t.y;
        return withTime && t.time ? out + ' ' + p2(t.hh) + ':' + p2(t.mm) : out;
    }
    root.fmtTanggal = function (v) { return fmt(v, false); };
    root.fmtTanggalJam = function (v) { return fmt(v, true); };
})(typeof window !== 'undefined' ? window : globalThis);
