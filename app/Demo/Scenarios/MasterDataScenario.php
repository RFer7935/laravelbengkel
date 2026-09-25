<?php

namespace App\Demo\Scenarios;

use App\Demo\DemoContext;
use App\Demo\Scenario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Scenario: Master Data setup for demo dataset.
 *
 * Creates:
 *  - ±60 products (motorcycle parts/oils/tyres, realistic names/brands)
 *  - 4 tier prices per product, base unit + some purchase units with conversion
 *  - Some product_type = 'service' (jasa)
 *  - ±8 suppliers
 *  - ±40 customers spread over tiers (1-4)
 *  - ±6 employees (mechanics with commission_percent)
 *
 * All via API where an endpoint exists (per contract).
 */
class MasterDataScenario implements Scenario
{
    public function setup(DemoContext $ctx): void
    {
        $this->createWarehouses($ctx);
        $this->createProducts($ctx);
        $this->createSuppliers($ctx);
        $this->createCustomers($ctx);
        $this->createEmployees($ctx);
    }

    /**
     * Create 3 warehouses (one per entity) via API.
     */
    protected function createWarehouses(DemoContext $ctx): void
    {
        $entities = DB::table('entities')->get();

        foreach ($entities as $i => $entity) {
            // Use entity name directly (entities are named 'Gudang A', 'Gudang B', 'Gudang C')
            $warehouseName = $entity->name;
            $warehouseCode = 'WH-' . substr($entity->name, -1); // WH-A, WH-B, WH-C

            // Check if warehouse already exists for this entity
            if (DB::table('warehouses')->where('entity_id', $entity->id)->exists()) {
                continue;
            }

            $ctx->as('gudang');
            $ctx->at('07:00');

            $ctx->post('/warehouses', [
                'name' => $warehouseName,
                'code' => $warehouseCode,
                'entity_id' => $entity->id,
                'address' => 'Jl. Gudang ' . $entity->name . ' No. ' . ($i + 1),
                'is_active' => true,
            ]);
        }
    }

    public function day(Carbon $date, DemoContext $ctx): void
    {
        // Master data doesn't change daily.
    }

    /**
     * Create ~60 products via API.
     */
    protected function createProducts(DemoContext $ctx): void
    {
        $ctx->as('admin');

        $pcs    = 1;  // unit 'Pcs'
        $dus    = 2;  // unit 'Dus'

        $cats = [1, 2, 3, 4, 5, 6]; // Oli, Ban, Rem, Transmisi, Kelistrikan, Suku Cadang
        $brands = [null, 2, 3, 4, 5, 6, 7]; // null or: Shell, Honda, GS Astra, Yamaha, Pirelli, NGK

        // Product name templates by category
        $productNames = [
            1 => ['Oli Mesin', 'Oli Gardan', 'Oli Pelumas', 'Oli 2T', 'Oli 4T'],
            2 => ['Ban Luar', 'Ban Dalam', 'Velg Aluminium', 'Velg Steel', 'Ban Tubeless'],
            3 => ['Kampas Rem Depan', 'Kampas Rem Belakang', 'Disc Pad', 'Shoe Set'],
            4 => ['Rantai 520', 'Rantai 530', 'V-Belt', 'Gear Cover', 'Sabon Rantai'],
            5 => ['Aki 12V', 'Busi NGK', 'Busi Denso', 'Kabel Koil', 'Fuse 5A'],
            6 => ['Filter Udara', 'Filter Oli', 'Busi Cadar', 'Piston Ring', 'Gasket'],
        ];

        $baseNames = ['Standard', 'Premium', 'Racing', 'Sport', 'Economy'];

        $ctx->at('08:30');

        $count = 0;
        $target = $ctx->scale === 'small' ? 5 : 60; // small: 5 products + 1 service = 6 total
        $serviceCount = 0;
        $serviceTargets = $ctx->scale === 'small' ? 1 : 6;

        // Regular products
        foreach ($cats as $catId) {
            foreach ($baseNames as $base) {
                $brand = $brands[mt_rand(0, count($brands) - 1)];
                $suffix = $ctx->faker->randomElement(['10W-40', '15W-40', '20W-50', '5W-30', '']);
                $name = $productNames[$catId][mt_rand(0, count($productNames[$catId]) - 1)]
                    . ' ' . $base . ($suffix ? ' ' . $suffix : '');

                $tier1 = $this->priceForName($name);
                $payload = [
                    'name'             => $name,
                    'sku'              => 'SKU-' . strtoupper($ctx->faker->bothify('???')) . '-' . $count,
                    'category_id'      => $catId,
                    'brand_id'         => $brand,
                    'base_unit_id'     => $pcs,
                    'rack_location_id' => mt_rand(1, 4),
                    'product_type'     => 'product',
                    'price_tier_1'     => $tier1,
                    'price_tier_2'     => $this->round500($tier1 * 0.95),
                    'price_tier_3'     => $this->round500($tier1 * 0.90),
                    'price_tier_4'     => $this->round500($tier1 * 0.85),
                    'min_stock_threshold' => mt_rand(2, 5),
                    'is_flagged_for_alert' => true,
                    'hpp_method'       => 'fifo',
                    'is_sellable'      => true,
                    'is_original'      => $ctx->faker->boolean(20),
                ];

                $resp = $ctx->post('/products', $payload);
                if (isset($resp['id'])) {
                    $ctx->registerId('products', $resp['id']);

                    // Some products get unit conversions (box→pcs)
                    if (mt_rand(0, 3) === 0 && $catId === 1) {
                        // Oli in dus (box) - conversion: 1 dus = 12 pcs
                        $ctx->put("/products/{$resp['id']}", [
                            'unit_conversions' => [
                                ['from_unit_id' => $dus, 'to_unit_id' => $pcs, 'conversion_factor' => 12],
                            ],
                        ]);
                    }
                }

                $count++;
                if ($count >= $target) break 2;
            }
            if ($count >= $target) break;
        }

        // Service products (jasa)
        $services = [
            'Service Ganti Oli Mesin',
            'Service Ganti Busi',
            'Service Rantai & Pelumasan',
            'Service Ganti Kampas Rem',
            'Service Tune Up',
            'Servis Ringkas',
        ];

        foreach ($services as $index => $svc) {
            // Services/jasa 20k–150k, rounded to 500
            $tier1 = $this->round500(mt_rand(40, 300) * 500); // 20k–150k
            if ($index >= $serviceTargets) {
                break;
            }
            $payload = [
                'name'             => $svc,
                'sku'              => 'JASA-' . strtoupper($ctx->faker->bothify('???')),
                'category_id'      => $cats[5], // Suku Cadang
                'brand_id'         => null,
                'base_unit_id'     => $pcs,
                'rack_location_id' => null,
                'product_type'     => 'service',
                'price_tier_1'     => $tier1,
                'price_tier_2'     => $this->round500($tier1 * 0.95),
                'price_tier_3'     => $this->round500($tier1 * 0.90),
                'price_tier_4'     => $this->round500($tier1 * 0.85),
                'min_stock_threshold' => 0,
                'is_flagged_for_alert' => false,
                'hpp_method'       => 'fifo',
                'is_sellable'      => true,
                'is_original'      => false,
            ];

            $resp = $ctx->post('/products', $payload);
            if (isset($resp['id'])) {
                $ctx->registerId('products', $resp['id']);
                $ctx->registerId('services', $resp['id']);
            }
            $serviceCount++;
        }
    }

    /**
     * Realistic retail price (price_tier_1) by product kind, rounded to 500.
     *
     * Bands (Rp): oil 1L 45k–140k, 2T oil 25k–60k, gear oil 20k–45k,
     * tyre/velg 180k–750k, battery/aki 250k–950k, chain/gear set 150k–450k,
     * brake pad/shoe 35k–120k, filter 25k–90k, spark plug 15k–60k,
     * bulb/lamp 10k–45k, cable/fuse 20k–70k.
     */
    protected function priceForName(string $name): int
    {
        $n = strtolower($name);

        $pick = fn (int $minStep, int $maxStep) => $this->round500(mt_rand($minStep, $maxStep) * 500);

        if (str_contains($n, '2t')) {
            return $pick(50, 120);    // 25k–60k
        }
        if (str_contains($n, 'gardan')) {
            return $pick(40, 90);     // 20k–45k
        }
        if (str_contains($n, 'oli')) {
            return $pick(90, 280);    // 45k–140k
        }
        if (str_contains($n, 'ban') || str_contains($n, 'velg')) {
            return $pick(360, 1500);  // 180k–750k
        }
        if (str_contains($n, 'aki')) {
            return $pick(500, 1900);  // 250k–950k
        }
        if (str_contains($n, 'rantai') || str_contains($n, 'v-belt') || str_contains($n, 'gear')) {
            return $pick(300, 900);   // 150k–450k
        }
        if (str_contains($n, 'kampas') || str_contains($n, 'disc') || str_contains($n, 'shoe')) {
            return $pick(70, 240);    // 35k–120k
        }
        if (str_contains($n, 'filter')) {
            return $pick(50, 180);    // 25k–90k
        }
        if (str_contains($n, 'busi')) {
            return $pick(30, 120);    // 15k–60k
        }
        if (str_contains($n, 'kabel') || str_contains($n, 'fuse')) {
            return $pick(40, 140);    // 20k–70k
        }
        // fallback: generic small part 10k–45k
        return $pick(20, 90);
    }

    protected function round500(float $v): int
    {
        return (int) (round($v / 500) * 500);
    }

    /**
     * Create ~8 suppliers via API.
     */
    protected function createSuppliers(DemoContext $ctx): void
    {
        $ctx->as('gudang');

        $supplierData = [
            ['PT Yamaha Hendis', 'Darmo', '021-5551234', 'Jl. Raya Kebun Binatang 12'],
            ['CV Sakti Motor', 'Joko', '022-667890', 'Jl. Ir. H. Juanda No. 45, Bandung'],
            ['PT Astra Otoparts', 'Hendro', '021-12345678', 'Jl. Raya Bekasi Km 12, Jakarta Timur'],
            ['Sinar Jaya Motor', 'Agus', '0812-3456-7890', 'Jl. Merdeka No. 45, Bandung'],
            ['Yamaha Genuine Parts', 'Rina', '0274-11223344', 'Jl. Ring Road Utara, Yogyakarta'],
            ['PT Motora Mandiri', 'Doni', '021-776655', 'Pasar Minggu, Jakarta Selatan'],
            ['Jaya Motor Abadi', 'Budi', '0857112233', 'Jl. Pemuda No. 4, Surabaya'],
            ['PT Sentosa Jaya', 'Citra', '0818223344', 'Gd. Sentosa Lt. 4, Karawaci'],
        ];

        if ($ctx->scale === 'small') {
            $supplierData = array_slice($supplierData, 0, 2);
        }

        foreach ($supplierData as $i => $s) {
            $ctx->at('07:30');
            $resp = $ctx->post('/suppliers', [
                'name'          => $s[0],
                'contact_person'=> $s[1],
                'phone'         => $s[2],
                'address'       => $s[3],
            ]);
            if (isset($resp['id'])) {
                $ctx->registerId('suppliers', $resp['id']);
            }
        }

        // Also register existing suppliers from the seeder
        foreach (DB::table('suppliers')->pluck('id') as $sid) {
            $ctx->registerId('suppliers', (int) $sid);
        }
    }

    /**
     * Create ~40 customers spread over tiers 1-4 via API.
     */
    protected function createCustomers(DemoContext $ctx): void
    {
        $ctx->as('kasir');

        $businessTypes = ['retail', 'bengkel', 'langganan', 'dealer'];

        $customerCount = $ctx->scale === 'small' ? 4 : 40;
        for ($i = 1; $i <= $customerCount; $i++) {
            $ctx->at('07:45');
            $tier = mt_rand(1, 4);
            $resp = $ctx->post('/customers', [
                'name'          => 'Customer ' . $i . ' ' . $ctx->faker->lastName(),
                'phone'         => '08' . str_pad((string) mt_rand(100000000, 999999999), 10, '0', STR_PAD_LEFT),
                'address'       => $ctx->faker->city() . ', ' . $ctx->faker->state(),
                'business_type' => $businessTypes[mt_rand(0, count($businessTypes) - 1)],
                'price_tier'    => $tier,
            ]);
            if (isset($resp['id'])) {
                $ctx->registerId('customers', $resp['id']);
            }
        }

        // Also register existing customers from the seeder
        foreach (DB::table('customers')->pluck('id') as $cid) {
            $ctx->registerId('customers', (int) $cid);
        }
    }

    /**
     * Ensure ±6 employees exist. The DatabaseSeeder already creates 6
     * (with commission_percent). Register them in the ID registry.
     */
    protected function createEmployees(DemoContext $ctx): void
    {
        $ctx->as('admin');

        // Register existing employees created by EmployeeSeeder
        foreach (DB::table('employees')->pluck('id') as $eid) {
            $ctx->registerId('employees', (int) $eid);
        }

        // Create 2 additional mechanics via API if fewer than 6 exist
        $existing = DB::table('employees')->count();
        if ($existing < 6) {
            $mechanics = [
                ['Rizky Wijaya', 'Montir', 3500000, 8.00],
                ['Dewi Sari', 'Montir', 3200000, 10.00],
            ];
            foreach ($mechanics as $m) {
                $ctx->at('08:00');
                $resp = $ctx->post('/employees', [
                    'name'              => $m[0],
                    'position'          => $m[1],
                    'base_salary'       => $m[2],
                    'commission_percent'=> $m[3],
                    'is_active'         => true,
                ]);
                if (isset($resp['id'])) {
                    $ctx->registerId('employees', $resp['id']);
                }
            }
        }

        // Ensure pegawai_bengkel user is linked to an employee
        $pegawaiUserId = DB::table('users')->where('username', 'pegawai_bengkel')->value('id');
        if ($pegawaiUserId) {
            $linkedEmp = DB::table('employees')
                ->where('user_id', $pegawaiUserId)->first();
            if (! $linkedEmp) {
                // Link the first mechanic without a user_id
                $unlinked = DB::table('employees')
                    ->whereNull('user_id')->first();
                if ($unlinked) {
                    DB::table('employees')
                        ->where('id', $unlinked->id)
                        ->update(['user_id' => $pegawaiUserId]);
                    $ctx->registerId('employees', (int) $unlinked->id);
                }
            }
        }
    }
}