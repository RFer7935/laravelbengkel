<?php

namespace Tests\Feature;

use App\Http\Controllers\WarehouseController;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class K111ImportFailureReasonTest extends TestCase
{
    private function reason(\Throwable $e): string
    {
        $m = new \ReflectionMethod(WarehouseController::class, 'importFailureReason');
        $m->setAccessible(true);

        return $m->invoke(app(WarehouseController::class), $e);
    }

    public function test_domain_exception_message_unchanged(): void
    {
        $this->assertSame('Stok tidak cukup', $this->reason(new \DomainException('Stok tidak cukup')));
    }

    public function test_query_exception_uses_driver_message_without_sql(): void
    {
        $e = new QueryException('mysql', 'insert into products (name) values (?)', ['secret'], new \PDOException('x'));
        $e->errorInfo = ['22001', 1406, "Data too long for column 'name' at row 1"];

        $r = $this->reason($e);
        $this->assertSame("Gagal memproses baris ini: Data too long for column 'name' at row 1", $r);
        $this->assertStringNotContainsString('SQL:', $r);
        $this->assertStringNotContainsString('secret', $r);
    }

    public function test_query_exception_without_error_info_strips_sql_tail(): void
    {
        $e = new QueryException('mysql', 'select 1', [], new \PDOException("Table 'x' doesn't exist"));
        $e->errorInfo = null;

        $r = $this->reason($e);
        $this->assertStringContainsString("Table 'x' doesn't exist", $r);
        $this->assertStringNotContainsString('SQL:', $r);
    }

    public function test_other_throwable_includes_class_and_truncates(): void
    {
        $this->assertSame('Gagal memproses baris ini: RuntimeException: boom', $this->reason(new \RuntimeException('boom')));

        $long = $this->reason(new \RuntimeException(str_repeat('a', 500)));
        $this->assertLessThanOrEqual(mb_strlen('Gagal memproses baris ini: ') + 200, mb_strlen($long));
    }
}
