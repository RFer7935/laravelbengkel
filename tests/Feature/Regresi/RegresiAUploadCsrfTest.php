<?php

namespace Tests\Feature\Regresi;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Koko 28 Nov (K47): simpan produk dengan foto dari ponsel di jaringan LAN menjawab "CSRF token mismatch".
 * Penyebab: fetch multipart tanpa header X-CSRF-TOKEN. K47UploadCsrfTest menjaga rute produk;
 * tes ini menjaga SEMUA layar yang mengirim FormData lewat fetch.
 */
class RegresiAUploadCsrfTest extends TestCase
{
    /** Koko 28 Nov: setiap fetch multipart (foto/berkas/impor) wajib membawa token CSRF (K47) */
    public function test_setiap_fetch_formdata_membawa_header_csrf(): void
    {
        $found = 0;
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $src = $file->getContents();
            if (! preg_match_all('/body:\s*(fd|formData|form)\b/', $src, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($m[0] as [$hit, $offset]) {
                $found++;
                $window = substr($src, max(0, $offset - 500), 500 + strlen($hit));
                $this->assertTrue(
                    str_contains($window, 'X-CSRF-TOKEN') || str_contains($window, 'uploadHeaders'),
                    $file->getRelativePathname() . ' mengirim FormData tanpa header X-CSRF-TOKEN (byte ' . $offset . ')'
                );
            }
        }
        $this->assertGreaterThanOrEqual(5, $found, 'pemindai harus menemukan fetch multipart yang sudah ada');
    }

    /** Koko 28 Nov: header unggah form produk berisi token dan 419 ditampilkan sebagai pesan sesi berakhir (K47) */
    public function test_form_produk_unggah_pakai_token_dan_pesan_sesi_berakhir(): void
    {
        $src = file_get_contents(resource_path('views/admin/master-data.blade.php'));

        $this->assertMatchesRegularExpression("/uploadHeaders\s*=\s*\{[^}]*'X-CSRF-TOKEN'/", $src);
        $this->assertStringContainsString('Sesi berakhir', $src);
    }
}
