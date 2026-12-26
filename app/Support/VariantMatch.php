<?php

namespace App\Support;

use App\Models\ProductDetail;

/**
 * K218: "varian tersimpan mana yang dimaksud baris impor ini", dipakai impor, pratinjau dan ekspor saldo awal.
 * Satu objek per grup KODE ITEM. Varian berjudul kosong dikenali lewat nama produk (lama maupun baru).
 */
class VariantMatch
{
    public ?ProductDetail $default;
    public readonly array $rows; // urutan proses
    private array $stored;       // varian sebelum impor, varian utama dulu
    private array $first;
    private bool $asMain;
    private array $exact = [];
    private array $claimed = []; // id varian yang dicocokkan persis oleh suatu baris grup

    /**
     * @param iterable<ProductDetail> $details varian tersimpan produk
     * @param string[] $names nama produk; bila berganti lewat impor: [lama, baru]
     */
    public function __construct(iterable $details, private bool $isNewProduct, array $itemRows, private array $names)
    {
        $this->stored = collect($details)->sortBy([['is_default', 'desc'], ['id', 'asc']])->values()->all();
        $this->default = $this->stored[0] ?? null;
        $this->first = $itemRows[0];

        // K216: produk lama tanpa varian + ada baris bernama -> baris tanpa judul/kemasan jadi varian utama (diproses dulu),
        // supaya harga varian tambahan (mis. Dus) tidak menimpa harga jual produk
        $isNamed = fn ($r) => $r['judul_item'] !== '' || ($r['kemasan'] ?? '') !== '';
        $this->asMain = !$isNewProduct && !$this->default && collect($itemRows)->contains($isNamed);
        $this->rows = $this->asMain ? collect($itemRows)->sortBy(fn ($r) => (int) $isNamed($r))->values()->all() : array_values($itemRows);

        foreach ($this->stored as $d) {
            foreach ($this->titlesOf($d) as $t) {
                $this->exact[self::key($t, $d->kemasan)] ??= $d;
            }
        }
        foreach ($this->rows as $r) {
            $d = $this->unnamed($r) ? null : ($this->exact[self::key($this->title($r), $r['kemasan'] ?? '')] ?? null);
            if ($d) $this->claimed[$d->id] = true;
        }
    }

    public static function key(?string $title, ?string $kemasan): string
    {
        return mb_strtolower(trim((string) $title)) . '|' . mb_strtolower(trim((string) $kemasan));
    }

    /** Buang karakter kontrol yang juga dibuang ekspor, lalu CR/LF/tab/NBSP/spasi ganda jadi satu spasi. */
    public static function clean(?string $s): string
    {
        $s = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $s);

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $s) ?? $s); // UTF-8 rusak: biarkan apa adanya
    }

    /** Baris tanpa judul/kemasan pada produk lama = varian utama, tidak pernah membuat varian. */
    public function unnamed(array $row): bool
    {
        return !$this->isNewProduct && !$this->asMain && $row['judul_item'] === '' && ($row['kemasan'] ?? '') === '';
    }

    public function title(array $row): string
    {
        return $row['judul_item'] ?: ($this->first['nama_item'] ?: (string) end($this->names));
    }

    /** null = baris ini membuat varian baru (atau, bila unnamed, produk belum punya varian). */
    public function find(array $row): ?ProductDetail
    {
        if ($this->unnamed($row)) return $this->default;

        $judul = $row['judul_item'];
        $kemasan = $row['kemasan'] ?? '';
        $title = $this->title($row);
        if ($d = $this->exact[self::key($title, $kemasan)] ?? null) return $d;

        $wanted = self::key(self::clean($title), self::clean($kemasan));
        foreach ($this->unclaimed() as $d) {
            foreach ($this->titlesOf($d) as $t) {
                if (self::key(self::clean($t), self::clean($d->kemasan)) === $wanted) return $d;
            }
        }

        // K216: produk lama, hanya salah satu JUDUL ITEM / KEMASAN terisi -> cocokkan yang terisi saja
        // (default dulu); >1 non-default = ambigu
        if ($this->isNewProduct || ($judul === '') === ($kemasan === '')) return null;
        $same = $this->filterBy($this->stored, $judul, $kemasan, fn ($v) => (string) $v)
            ?: $this->filterBy($this->unclaimed(), $judul, $kemasan, self::clean(...));
        if ($this->default && in_array($this->default, $same, true)) return $this->default;

        return count($same) === 1 ? $same[0] : null;
    }

    /** Varian baru jadi default: produk belum punya varian, atau baris pertama lengkap (ada NAMA ITEM + HARGA JUAL). */
    public function becomesDefault(array $row): bool
    {
        return !$this->default || (!$this->isNewProduct && $row['row_number'] === $this->first['row_number']
            && $this->first['nama_item'] !== '' && $row['harga_jual'] !== null);
    }

    public function add(array $row, ProductDetail $detail): void
    {
        if ($this->becomesDefault($row)) $this->default = $detail;
        $this->exact[self::key($this->title($row), $row['kemasan'] ?? '')] = $detail;
    }

    /** Judul kosong tetap kosong bila JUDUL ITEM hanya nama produk (isian ekspor). */
    public function keepsBlankTitle(ProductDetail $detail, string $judul): bool
    {
        $norm = fn ($v) => mb_strtolower(self::clean($v));

        return self::clean($detail->title) === '' && in_array($norm($judul), array_map($norm, $this->names), true);
    }

    private function titlesOf(ProductDetail $d): array
    {
        return self::clean($d->title) === '' ? $this->names : [$d->title];
    }

    private function unclaimed(): array
    {
        return array_filter($this->stored, fn ($d) => !isset($this->claimed[$d->id]));
    }

    private function filterBy(array $details, string $judul, string $kemasan, \Closure $prep): array
    {
        $norm = fn ($v) => mb_strtolower(trim($prep((string) $v)));

        return array_values(array_filter($details, fn ($d) => $judul === ''
            ? $norm($d->kemasan) === $norm($kemasan)
            : in_array($norm($judul), array_map($norm, $this->titlesOf($d)), true)));
    }
}
