<?php

namespace App\Services;

/**
 * K227: satu pembagian total bon ke modal per baris (unit_cost), dipakai bon baru, Ubah Bon, dan Koreksi bon Include.
 * Fungsi murni. InvoiceCostService (Harga Modal Faktur, sudah termasuk PPN) sengaja terpisah.
 */
class ReceivingCostService
{
    /**
     * @param  list<array{total: float, base: float, fallback: float}>  $lines  total = nilai baris sesudah potongan item,
     *         base = jumlah satuan dasar, fallback = harga per satuan dasar bila base 0.
     * @return array{pajak_persen: float, pajak_nominal: float, total_akhir: float, lines: list<array{net: float, unit_cost: float}>}
     *         net = total - Potongan Faktur + Biaya Lain milik baris itu (pada mode include masih memuat PPN).
     */
    public static function allocate(array $lines, float $pot, float $biaya, string $taxMode, float $pajakPersen, float $pajakNominal): array
    {
        $totalPriceSum = 0.0;
        foreach ($lines as $l) {
            $totalPriceSum += $l['total'];
        }
        $taxable = $totalPriceSum - $pot + $biaya;
        $include = $taxMode === 'include';
        if ($taxMode === 'non') {
            $pajakPersen = 0.0;
            $pajakNominal = 0.0;
            $totalAkhir = $taxable;
        } elseif ($include) {
            // Harga item sudah memuat PPN: pajak dihitung server, tidak ditambahkan lagi.
            $pajakNominal = round($taxable * $pajakPersen / (100 + $pajakPersen), 2);
            $totalAkhir = $taxable;
        } else {
            $totalAkhir = $taxable + $pajakNominal;
        }
        $totalAkhir = round($totalAkhir, 2);

        // Baris penyerap sisa pembulatan: baris terakhir. Pada mode include, baris terakhir yang bernilai,
        // supaya bonus (harga 0) tetap bermodal 0 dan tidak pernah minus.
        $absorb = count($lines) - 1;
        if ($include) {
            for ($i = $absorb; $i >= 0; $i--) {
                if ($lines[$i]['total'] > 0) {
                    $absorb = $i;
                    break;
                }
            }
        }

        // Potongan Faktur dan Biaya Lain dibagi sesuai nilai baris.
        $net = [];
        $potSoFar = 0.0;
        $biayaSoFar = 0.0;
        foreach ($lines as $i => $l) {
            if ($i === $absorb) {
                continue;
            }
            $weight = $totalPriceSum > 0 ? $l['total'] / $totalPriceSum : 0;
            $alokasiPot = round($pot * $weight, 2);
            $alokasiBiaya = round($biaya * $weight, 2);
            $potSoFar += $alokasiPot;
            $biayaSoFar += $alokasiBiaya;
            $net[$i] = $l['total'] - $alokasiPot + $alokasiBiaya;
        }
        $net[$absorb] = $lines[$absorb]['total'] - round($pot - $potSoFar, 2) + round($biaya - $biayaSoFar, 2);

        // Σ(base × unit_cost) = total_akhir − pajak_nominal. Pada mode include tiap baris melepas porsi PPN-nya sendiri
        // (tanpa dibulatkan). unit_cost decimal(15,6); baris penyerap mengambil sisanya.
        $unit = [];
        $sum = 0.0;
        foreach ($lines as $i => $l) {
            if ($i === $absorb) {
                continue;
            }
            $ppn = ($include && $taxable > 0) ? $pajakNominal * $net[$i] / $taxable : 0.0;
            $unit[$i] = $l['base'] > 0 ? (float) round(($net[$i] - $ppn) / $l['base'], 6) : $l['fallback'];
            $sum += $l['base'] * $unit[$i];
        }
        $base = $lines[$absorb]['base'];
        $unit[$absorb] = $base > 0 ? (float) round(($totalAkhir - $pajakNominal - $sum) / $base, 6) : $lines[$absorb]['fallback'];

        $out = [];
        foreach (array_keys($lines) as $i) {
            $out[$i] = ['net' => $net[$i], 'unit_cost' => $unit[$i]];
        }

        return ['pajak_persen' => $pajakPersen, 'pajak_nominal' => $pajakNominal, 'total_akhir' => $totalAkhir, 'lines' => $out];
    }
}
