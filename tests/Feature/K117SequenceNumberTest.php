<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Support\SequenceNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K117: helper nomor urut (batas 9->10, 9999->10000, 999->1000) + penjaga agar generator baru tidak melewati helper. */
class K117SequenceNumberTest extends TestCase
{
    use RefreshDatabase;

    private function seed_(string $prefix, int $width, array $seqs): void
    {
        foreach ($seqs as $n) {
            JournalEntry::create([
                'entry_number' => $prefix . str_pad((string) $n, $width, '0', STR_PAD_LEFT),
                'entry_date' => '2026-12-01', 'posting_period' => '2026-12', 'description' => 'seed', 'posted_at' => now(),
            ]);
        }
    }

    private function next(string $prefix, int $width): string
    {
        return SequenceNumber::next(JournalEntry::query(), 'entry_number', $prefix, $width);
    }

    public function test_empty_starts_at_one(): void
    {
        $this->assertSame('X-0001', $this->next('X-', 4));
    }

    public function test_width_1_goes_9_to_10(): void
    {
        $this->seed_('A-', 1, [8, 9]);
        $this->assertSame('A-10', $this->next('A-', 1));
    }

    public function test_width_4_goes_9999_to_10000_to_10001(): void
    {
        $this->seed_('B-', 4, [9998, 9999]);
        $this->assertSame('B-10000', $this->next('B-', 4));
        $this->seed_('B-', 4, [10000]);
        $this->assertSame('B-10001', $this->next('B-', 4));
    }

    public function test_width_3_goes_999_to_1000_to_1001(): void
    {
        $this->seed_('C-', 3, [998, 999]);
        $this->assertSame('C-1000', $this->next('C-', 3));
        $this->seed_('C-', 3, [1000]);
        $this->assertSame('C-1001', $this->next('C-', 3));
    }

    public function test_other_prefix_is_ignored(): void
    {
        $this->seed_('D-', 4, [50]);
        $this->seed_('E-', 4, [12345]);
        $this->assertSame('D-0051', $this->next('D-', 4));
    }

    /** Penjaga: generator nomor urut baru (str_pad + urut kolom nomor) wajib lewat App\Support\SequenceNumber. */
    public function test_no_sequence_generator_bypasses_the_helper(): void
    {
        $offenders = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php' || $file->getFilename() === 'SequenceNumber.php') {
                continue;
            }
            $src = file_get_contents($file->getPathname());
            $padsSequence = str_contains($src, 'STR_PAD_LEFT');
            $ordersByNumber = preg_match("/orderBy(Desc)?\(\s*'[a-z_.]*(number|_no|_code|seq)[a-z_]*'/i", $src);
            if ($padsSequence && $ordersByNumber) {
                $offenders[] = str_replace(base_path() . '/', '', $file->getPathname());
            }
        }
        $this->assertSame([], $offenders, 'Pakai App\Support\SequenceNumber::next() untuk nomor urut: ' . implode(', ', $offenders));
    }
}
