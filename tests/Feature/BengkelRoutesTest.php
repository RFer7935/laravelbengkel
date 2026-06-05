<?php

namespace Tests\Feature;

use Tests\TestCase;

class BengkelRoutesTest extends TestCase
{
    /**
     * Test that all core ERP & POS pages return 200 OK.
     */
    public function test_pos_page_returns_successful_response(): void
    {
        $response = $this->get('/transaksi-pos');
        $response->assertStatus(200);
    }

    public function test_master_data_page_returns_successful_response(): void
    {
        $response = $this->get('/admin/master-data');
        $response->assertStatus(200);
    }

    public function test_pelanggan_page_returns_successful_response(): void
    {
        $response = $this->get('/admin/pelanggan');
        $response->assertStatus(200);
    }

    public function test_laporan_page_returns_successful_response(): void
    {
        $response = $this->get('/admin/laporan');
        $response->assertStatus(200);
    }

    public function test_pengaturan_page_returns_successful_response(): void
    {
        $response = $this->get('/admin/pengaturan');
        $response->assertStatus(200);
    }
}
