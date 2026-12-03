<?php

namespace App\Services;

use App\Exceptions\JournalException;
use App\Models\Entity;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * K97a: kantong Modal Awal per tahun (entitas kind `opening`: SALDO-AWAL = <2027, lalu MODAL-2028, ...).
 * Opsi "Dibayar dari MODAL AWAL (otomatis, terlama dulu)": kantong terlama dikuras dulu sampai kas 0, baru berikutnya.
 * Kurang saldo = PERINGATAN saja (keputusan pemilik): sisanya ditaruh di kantong TERBARU sehingga kasnya minus.
 */
class ModalAwalService
{
    public const AUTO = 'auto';

    /** Peringatan terakhir; pemanggil (controller) mengambilnya lewat takeWarning(). */
    private static ?string $warning = null;

    public function __construct(protected IntercompanyService $ic, protected OwnerSettlementService $os)
    {
    }

    /** Ubah payer_entity_id=auto dari form menjadi flag payer_auto_pool (panggil sebelum validasi). */
    public static function normalizePayer(Request $request): void
    {
        if ($request->input('payer_entity_id') === self::AUTO) {
            $request->merge(['payer_entity_id' => null, 'payer_auto_pool' => true]);
        } elseif ($request->has('payer_entity_id')) {
            $request->merge(['payer_auto_pool' => false]); // pilih pembayar lain = bukan otomatis lagi
        }
    }

    public static function takeWarning(): ?string
    {
        $w = self::$warning;
        self::$warning = null;

        return $w;
    }

    /** Kantong aktif, terlama dulu. */
    public function pools(): Collection
    {
        return Entity::active()->pools()->get();
    }

    /** Kas (1-1110 + 1-1120) sebuah kantong. */
    public function cash(Entity $pool): float
    {
        return $this->os->cash($pool->id);
    }

    public function totalCash(): float
    {
        return round($this->pools()->sum(fn ($p) => $this->cash($p)), 2);
    }

    /**
     * Rencana pemecahan $amount: kantong terlama dulu, per kantong akun kas pilihan lalu akun kas lainnya,
     * sebatas saldo positif. Sisa (kurang saldo) menimpa kantong terbaru di akun pilihan.
     *
     * @return array{slices: array<int,array{0:Entity,1:array<string,float>}>, shortfall: float}
     */
    public function plan(float $amount, string $preferredCash = '1-1110', ?int $excludeEntityId = null): array
    {
        $pools = $this->pools()->reject(fn ($p) => $p->id === $excludeEntityId)->values();
        if ($pools->isEmpty()) {
            throw new JournalException('Tidak ada kantong Modal Awal yang bisa dipakai.');
        }
        $accounts = array_values(array_unique(array_merge([$preferredCash], OwnerSettlementService::CASH_ACCOUNTS)));
        $left = round($amount, 2);
        $slices = [];
        foreach ($pools as $pool) {
            $take = [];
            foreach ($accounts as $code) {
                if ($left <= 0) {
                    break;
                }
                $bal = $this->os->cash($pool->id, [$code]);
                $x = round(min($left, max($bal, 0)), 2);
                if ($x > 0) {
                    $take[$code] = $x;
                    $left = round($left - $x, 2);
                }
            }
            if ($take) {
                $slices[] = [$pool, $take];
            }
        }
        $shortfall = max($left, 0.0);
        if ($shortfall > 0) {
            $newest = $pools->last();
            $idx = collect($slices)->search(fn ($sl) => $sl[0]->id === $newest->id);
            if ($idx === false) {
                $slices[] = [$newest, [$preferredCash => $shortfall]];
            } else {
                $slices[$idx][1][$preferredCash] = round(($slices[$idx][1][$preferredCash] ?? 0) + $shortfall, 2);
            }
        }

        return ['slices' => $slices, 'shortfall' => round($shortfall, 2)];
    }

    /** Bayar kewajiban $beneficiary dari kantong Modal Awal (otomatis). Mengisi peringatan bila kurang. */
    public function settle(Entity $beneficiary, float $amount, string $sourceType, int $sourceId, Carbon $date, string $memo, string $debitAccount, string $preferredCash = '1-1110', ?int $createdBy = null): JournalEntry
    {
        $plan = $this->plan($amount, $preferredCash, $beneficiary->id);
        $entry = $this->ic->settleMany($plan['slices'], $beneficiary, $sourceType, $sourceId, $date, $memo, $debitAccount, $createdBy);
        $this->warnShortfall($plan['shortfall']);

        return $entry;
    }

    /** Hanya sisi penalang (gaji: jurnal beneficiary-nya dibuat sendiri). */
    public function payerLegsOnly(Entity $beneficiary, float $amount, string $sourceType, int $sourceId, Carbon $date, string $memo, ?int $createdBy, int $beneficiaryJournalId): void
    {
        $plan = $this->plan($amount, '1-1110', $beneficiary->id);
        $this->ic->postPayerSlices($plan['slices'], $beneficiary, $sourceType, $sourceId, $date, $memo, $createdBy, $beneficiaryJournalId);
        $this->warnShortfall($plan['shortfall']);
    }

    private function warnShortfall(float $shortfall): void
    {
        if ($shortfall > 0) {
            self::$warning = 'Saldo Modal Awal kurang Rp ' . number_format($shortfall, 0, ',', '.') . ': saldo kantong terbaru menjadi minus.';
        }
    }
}
