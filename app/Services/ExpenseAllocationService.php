<?php

namespace App\Services;

use App\Models\Entity;
use App\Models\Expense;
use Illuminate\Validation\ValidationException;

/**
 * K95c: membagi satu pengeluaran ke satu/lebih entitas (100% atau persentase).
 */
class ExpenseAllocationService
{
    /**
     * Ganti seluruh alokasi pengeluaran. $rows = [['entity_id' => 1, 'percent' => 60], ...].
     * Satu baris = 100%. Sisa pembulatan jatuh ke baris terakhir.
     *
     * @throws ValidationException bila total persentase bukan 100.
     */
    public function sync(Expense $expense, array $rows): void
    {
        $rows = array_values($rows);
        $sum = array_sum(array_map(fn ($r) => (float) $r['percent'], $rows));
        if (count($rows) === 0 || abs($sum - 100) > 0.0001) {
            throw ValidationException::withMessages(['allocations' => ['Total persentase harus 100%']]);
        }

        $total = round((float) $expense->amount, 2);
        $paid = 0.0;
        $last = count($rows) - 1;

        $expense->allocations()->delete();
        foreach ($rows as $i => $r) {
            $pct = (float) $r['percent'];
            $amt = $i === $last ? round($total - $paid, 2) : round($total * $pct / 100, 2);
            $paid += $amt;
            $expense->allocations()->create([
                'entity_id' => (int) $r['entity_id'],
                'percent'   => $pct,
                'amount'    => $amt,
            ]);
        }

        // Kompatibilitas mundur: entity_id = entitas tunggal, NULL bila dibagi persen.
        $expense->forceFill([
            'entity_id'       => $last === 0 ? (int) $rows[0]['entity_id'] : null,
            'allocation_type' => $last === 0 ? 'entity' : 'percent',
        ])->saveQuietly();
        $expense->unsetRelation('allocations');
    }

    /** Ubah nominal tanpa mengubah persentase (dipakai saat amount diedit). */
    public function resync(Expense $expense): void
    {
        $rows = $expense->allocations()->get(['entity_id', 'percent'])->toArray();
        if ($rows) {
            $this->sync($expense, $rows);
        }
    }

    /**
     * Pastikan pengeluaran punya baris alokasi (data lama / dibuat langsung tanpa API).
     * entity_id terisi -> 100% ke entitas itu; kosong -> dibagi rata ke 3 pemilik; tanpa pemilik -> ABC.
     */
    public function ensure(Expense $expense)
    {
        if ($expense->allocations()->exists()) {
            return $expense->allocations()->get();
        }

        if ($expense->entity_id) {
            $rows = [['entity_id' => $expense->entity_id, 'percent' => 100]];
        } else {
            $owners = Entity::owners()->bookable()->pluck('id')->all();
            $n = count($owners);
            if ($n === 0) {
                $rows = [['entity_id' => Entity::abc()->id, 'percent' => 100]];
            } else {
                $rows = [];
                foreach ($owners as $i => $id) {
                    $rows[] = ['entity_id' => $id, 'percent' => $i === $n - 1 ? round(100 - round(100 / $n, 4) * ($n - 1), 4) : round(100 / $n, 4)];
                }
            }
        }

        $keepEntity = $expense->entity_id;
        $keepType = $expense->allocation_type;
        $this->sync($expense, $rows);
        // Jangan mengubah kolom lama milik baris yang dibuat tanpa API.
        $expense->forceFill(['entity_id' => $keepEntity, 'allocation_type' => $keepType])->saveQuietly();

        return $expense->allocations()->get();
    }
}
