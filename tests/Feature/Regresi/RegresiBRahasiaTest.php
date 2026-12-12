<?php

namespace Tests\Feature\Regresi;

use Tests\TestCase;

/**
 * K131b: pemasang PC baru (K104) hanya bisa dicek di Windows asli, jadi yang bisa dijaga otomatis adalah
 * bahwa rahasia (token GHCR, APP_KEY klien) tidak pernah ikut ter-commit di repo dan skrip perakit tetap ada.
 */
class RegresiBRahasiaTest extends TestCase
{
    private function berkasDeploy(): array
    {
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('deploy/windows'), \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && $f->getSize() < 2_000_000) {
                $out[] = $f->getPathname();
            }
        }

        return $out;
    }

    /** Pemasang satu berkas .bat untuk PC baru (K104, Ko 7 Des): token GitHub dan APP_KEY tidak boleh ada di repo. */
    public function test_k104_deploy_windows_tidak_memuat_token_atau_app_key(): void
    {
        $berkas = $this->berkasDeploy();
        $this->assertNotEmpty($berkas);
        foreach ($berkas as $path) {
            $isi = file_get_contents($path);
            $this->assertDoesNotMatchRegularExpression('#gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,}#', $isi, $path . ' memuat token GitHub');
            $this->assertDoesNotMatchRegularExpression('#APP_KEY\s*=\s*base64:[A-Za-z0-9+/=]{40,}#', $isi, $path . ' memuat APP_KEY asli');
        }
    }

    /** Perakit instaler tetap ada dan tetap gagal jelas bila token tidak tersedia (tidak membuat zip tanpa login GHCR). */
    public function test_k104_perakit_instaler_ada_dan_menolak_tanpa_token(): void
    {
        $this->assertFileExists(base_path('deploy/windows/PASANG-BENGKEL-PRO.bat.tpl'));
        $this->assertFileExists(base_path('deploy/windows/pasang-pcbaru.ps1'));
        $build = file_get_contents(base_path('deploy/windows/build-paket-bat.sh'));
        $this->assertStringContainsString('ghcr-token.txt', $build);
        $this->assertMatchesRegularExpression('#exit 1#', $build);
        $ps = file_get_contents(base_path('deploy/windows/pasang-pcbaru.ps1'));
        $this->assertStringContainsString('--password-stdin', $ps);
    }
}
