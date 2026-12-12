<?php

namespace Tests\Feature\Regresi;

use Tests\TestCase;

/**
 * K71 (Koko 30 Nov: PC klien harus memperbarui diri). Skrip Windows tidak bisa dijalankan di CI,
 * jadi yang dijaga adalah urutan aman: unduh hanya app, backup dulu, baru ganti, versi terkunci dihormati.
 */
class RegresiAUpdateOtomatisTest extends TestCase
{
    private function bat(): string
    {
        return file_get_contents(base_path('deploy/windows/8-AUTO-UPDATE.bat'));
    }

    /** Koko 30 Nov: update otomatis hanya menyentuh app, tidak pernah database (K71). */
    public function test_update_otomatis_hanya_app_bukan_database(): void
    {
        $bat = $this->bat();
        $this->assertStringContainsString('docker compose pull --quiet app', $bat);
        $this->assertStringContainsString('docker compose up -d --no-deps app', $bat);
        $this->assertDoesNotMatchRegularExpression('/compose\s+(pull|up)[^\r\n]*\bdb\b/i', $bat);
    }

    /** Koko 30 Nov: data dicadangkan SEBELUM versi baru dinyalakan, dan gagal backup membatalkan update (K71). */
    public function test_backup_dulu_sebelum_ganti_versi(): void
    {
        $bat = $this->bat();
        $backup = strpos($bat, 'call 4-BACKUP-DB.bat auto');
        $up = strpos($bat, 'docker compose up -d --no-deps app');
        $this->assertNotFalse($backup);
        $this->assertNotFalse($up);
        $this->assertLessThan($up, $backup);
        $this->assertStringContainsString('Backup gagal, update dibatalkan', $bat);
    }

    /** Koko 30 Nov: versi yang dikunci operator (APP_IMAGE_TAG) tidak boleh diganti sendiri; tanpa versi baru tidak restart (K71). */
    public function test_versi_terkunci_dan_tanpa_versi_baru_dilewati(): void
    {
        $bat = $this->bat();
        $this->assertStringContainsString('APP_IMAGE_TAG', $bat);
        $this->assertStringContainsString('Versi dikunci pada %TAG% di .env, dilewati', $bat);
        $this->assertStringContainsString('if "%OLD%"=="%NEW%"', $bat);
        $this->assertFileExists(base_path('deploy/windows/9-ATUR-AUTO-UPDATE.bat'));
    }
}
