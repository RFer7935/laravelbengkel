<?php

namespace Tests\Feature\Regresi;

use App\Http\Controllers\WarehouseController;
use App\Support\SimpleXlsx;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/** K222: impor Data Master hemat memori tanpa mengubah hasil bacaan. */
class K222MemoriImporTest extends TestCase
{
    private function readRows(string $path): array
    {
        $file = new UploadedFile($path, 'impor.xlsx', null, null, true);

        return (new \ReflectionMethod(WarehouseController::class, 'readSpreadsheetRows'))->invoke(app(WarehouseController::class), $file);
    }

    public function test_hasil_baca_sama_dengan_to_array_pada_sheet_aktif(): void
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle('Petunjuk')->setCellValue('A1', 'bukan data');
        $sheet = $book->createSheet()->setTitle('Template');
        $sheet->setCellValueExplicit('A1', 'inline', DataType::TYPE_INLINE);
        $sheet->fromArray([8991234567890, 1.25, false, '=B1*2'], null, 'B1', true);
        $sheet->setCellValue('C3', 'setelah baris kosong');
        $book->setActiveSheetIndex(1);
        $path = tempnam(sys_get_temp_dir(), 'k222_');
        IOFactory::createWriter($book, 'Xlsx')->save($path);

        $expected = array_map(
            fn ($row) => array_map(fn ($c) => is_float($c) && $c == floor($c) && abs($c) < 1e15 ? (int) $c : $c, $row),
            IOFactory::load($path)->getActiveSheet()->toArray(null, true, false, false)
        );
        $rows = $this->readRows($path);
        unlink($path);

        $this->assertSame($expected, $rows);
        $this->assertSame(['inline', 8991234567890, 1.25, false], array_slice($rows[0], 0, 4));
    }

    public function test_workbook_dilepas_setelah_dibaca(): void
    {
        $xlsx = new SimpleXlsx('Template', array_map(fn ($i) => "K{$i}", range(1, 30)));
        for ($r = 0; $r < 1500; $r++) {
            $xlsx->addRow(array_map(fn ($i) => "nilai {$r}-{$i}", range(1, 30)));
        }
        $path = $xlsx->finish();

        gc_collect_cycles();
        $before = memory_get_usage();
        $rows = $this->readRows($path);
        $held = memory_get_usage() - $before;
        unlink($path);

        $this->assertCount(1501, $rows);
        // hasil baca + kelas yang baru dimuat ~20 MB; workbook PhpSpreadsheet yang tertinggal jauh di atas ini
        $this->assertLessThan(35 * 1048576, $held);
    }
}
