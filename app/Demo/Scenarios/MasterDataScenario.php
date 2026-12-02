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
    /** name => id cache, resolved at runtime from the DB/API. */
    protected array $categories = [];
    protected array $brands = [];
    protected array $units = [];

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
        // K95: hanya entitas gudang lama (kind legacy); entitas pemilik/ABC/SALDO-AWAL bukan gudang fisik.
        $entities = DB::table('entities')->where('kind', 'legacy')->orderBy('id')->get();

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
     * Create the curated motorcycle-workshop product catalog via the real API.
     *
     * A STATIC CATALOG of ±54 goods + 6 services. Every id (category, brand,
     * unit, rack) is resolved by NAME — never a hard-coded number — so AUTO_INCREMENT
     * drift under RefreshDatabase cannot break it. Missing entities are created
     * through POST /categories, POST /brands, POST /units when absent.
     */
    protected function createProducts(DemoContext $ctx): void
    {
        $ctx->as('admin');
        $ctx->at('08:30');

        $pcs = $this->resolveUnit($ctx, 'Pcs');

        $catalog = $this->catalog();
        $services = $this->services();

        if ($ctx->scale === 'small') {
            $catalog  = array_slice($catalog, 0, 5);
            $services = array_slice($services, 0, 1);
        }

        $i = 0;

        // Goods (with unit conversion only for rows that declare one).
        foreach ($catalog as $row) {
            [$name, $catName, $brandName, $tier1, $conv] = $row;

            $payload = [
                'name'             => $name,
                'sku'              => 'SKU-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'category_id'      => $this->resolveCategory($ctx, $catName),
                'brand_id'         => $this->resolveBrand($ctx, $brandName),
                'base_unit_id'     => $pcs,
                'rack_location_id' => $this->randomRackId(),
                'product_type'     => 'product',
                'price_tier_1'     => $tier1,
                'price_tier_2'     => $this->round500($tier1 * 0.95),
                'price_tier_3'     => $this->round500($tier1 * 0.90),
                'price_tier_4'     => $this->round500($tier1 * 0.85),
                'min_stock_threshold' => 3,
                'is_flagged_for_alert' => true,
                'hpp_method'       => 'lifo',
                'is_sellable'      => true,
                'is_original'      => false,
            ];

            if ($conv !== null) {
                [$unitName, $factor] = $conv;
                $fromUnit = $this->resolveUnit($ctx, $unitName);
                $payload['unit_conversions'] = [
                    ['from_unit_id' => $fromUnit, 'to_unit_id' => $pcs, 'conversion_factor' => $factor],
                ];
            }

            $resp = $ctx->post('/products', $payload);
            if (isset($resp['id'])) {
                $ctx->registerId('products', $resp['id']);
            }
            $i++;
        }

        // Service products (jasa) — fixed 15k–150k band, no physical location.
        $ctx->at('09:00');
        foreach ($services as $svc) {
            [$name, $tier1] = $svc;

            $payload = [
                'name'             => $name,
                'sku'              => 'JASA-' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'category_id'      => $this->resolveCategory($ctx, 'Suku Cadang'),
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
                'hpp_method'       => 'lifo',
                'is_sellable'      => true,
                'is_original'      => false,
            ];

            $resp = $ctx->post('/products', $payload);
            if (isset($resp['id'])) {
                $ctx->registerId('products', $resp['id']);
                $ctx->registerId('services', $resp['id']);
            }
            $i++;
        }
    }

    /**
     * Curated motorcycle-workshop catalog.
     * Each row: [name, category name, brand name, price_tier_1, [purchase unit name, factor] | null].
     * Prices stay within the realistic bands (oil 25k–140k, tyre 180k–750k, aki 250k–380k,
     * chain/gear 150k–350k, brake 48k–95k, filter 28k–90k, spark plug 15k–28k).
     *
     * POST /products response shape used: {id, name, sku, category_id, brand_id,
     *   base_unit_id, rack_location_id, product_type, price_tier_1..4,
     *   unit_conversions:[{id,from_unit_id,to_unit_id,conversion_factor}], ...}
     */
    protected function catalog(): array
    {
        return [
            // ---- Oli Mesin ----
            ['Oli Yamalube Silver 1L',     'Oli Mesin', 'Yamalube',   52000, ['Dus', 12]],
            ['Oli Motul 300V 1L',          'Oli Mesin', 'Motul',      98000, ['Dus', 12]],
            ['Oli Shell Advance 1L',       'Oli Mesin', 'Shell',      85000, ['Dus', 12]],
            ['Oli Castrol Power 1L',       'Oli Mesin', 'Castrol',   110000, ['Dus', 12]],
            ['Oli Yamalube 2T',            'Oli Mesin', 'Yamalube',   32000, ['Dus', 24]],
            ['Oli Gardan Esemka 80W-90',   'Oli Mesin', 'Shell',      38000, ['Dus', 6]],
            ['Oli Gardan Honda 80W-90',    'Oli Mesin', 'Honda',      42000,          null],
            ['Oli Mesin 4T Honda Beat',    'Oli Mesin', 'Honda',      55000, ['Dus', 12]],
            ['Oli Mesin 4T Yamaha Fino',   'Oli Mesin', 'Yamaha',     53000,          null],
            ['Oli Mesin 4T Suzuki',        'Oli Mesin', 'Yamalube',   58000,          null],
            ['Oli Pelumas Rantai SSS',     'Oli Mesin', 'SSS',        25000,          null],
            ['Oli Mesin 4T Honda Scoopy',   'Oli Mesin', 'Honda',      59000, ['Dus', 12]],
            // ---- Ban & Velg ----
            ['Ban FDR Sport XR 80/90-14',   'Ban & Velg', 'FDR',      245000,         null],
            ['Ban IRC Netrad 90/90-14',     'Ban & Velg', 'IRC',      210000,         null],
            ['Ban Tubeless Vario 125',     'Ban & Velg', 'Honda',     180000,         null],
            ['Ban Luar Hitachino 70/90-14','Ban & Velg', 'IRC',      175000,         null],
            ['Ban Dalam 90/90-12',         'Ban & Velg', 'Pirelli',   260000,         null],
            ['Velg Aluminium CNC',         'Ban & Velg', 'Pirelli',   650000,         null],
            ['Velg Steel Economy',         'Ban & Velg', 'FDR',       420000,         null],
            ['Ban Tubeless Matic 80/90-13','Ban & Velg', 'Honda',     195000,         null],
            ['Ban Luar Grip 90/90-14',     'Ban & Velg', 'IRC',       225000,         null],
            ['Velg Ring Alluminium',       'Ban & Velg', 'Pirelli',   580000,         null],
            ['Ban Luar Sport 80/100-14',   'Ban & Velg', 'FDR',       320000,         null],
            // ---- Kampas Rem ----
            ['Kampas Rem Depan Vario 125', 'Kampas Rem', 'AHM',       58000,          null],
            ['Kampas Rem Belakang Beat',   'Kampas Rem', 'Honda',      48000,          null],
            ['Kampas Rem Depan NMax',      'Kampas Rem', 'AHM',       62000,          null],
            ['Disc Pad Kijang 300',        'Kampas Rem', 'Pirelli',    95000,          null],
            ['Shoe Set Beat 125',          'Kampas Rem', 'Honda',      52000,          null],
            ['Kampas Rem Depan Scoopy',    'Kampas Rem', 'AHM',       49000,          null],
            // ---- Transmisi & Rantai ----
            ['Rantai SSS 428H-120L',       'Transmisi & Rantai', 'SSS',    185000, null],
            ['Rantai 520 Racing',          'Transmisi & Rantai', 'SSS',    220000, null],
            ['Rantai 530 Heavy Duty',      'Transmisi & Rantai', 'SSS',    280000, null],
            ['V-Belt Mitas 900mm',         'Transmisi & Rantai', 'Mitas',  165000, null],
            ['Gear Set 4 Langkah',         'Transmisi & Rantai', 'Yamaha', 350000, null],
            ['Sabon Rantai SSS',           'Transmisi & Rantai', 'SSS',     35000, null],
            ['Rantai 525 Standard',        'Transmisi & Rantai', 'SSS',    195000, null],
            ['V-Belt Alternator Beat',     'Transmisi & Rantai', 'Honda',  110000, null],
            ['Gear Oil 80W-90 Esemka',     'Transmisi & Rantai', 'Shell',   45000, ['Dus', 6]],
            ['Rantai 428 Standard',        'Transmisi & Rantai', 'SSS',    175000, null],
            // ---- Kelistrikan ----
            ['Aki GS Astra GTZ5S',         'Kelistrikan', 'GS Astra', 285000, null],
            ['Aki Yuasa 12V 5Ah',          'Kelistrikan', 'GS Astra', 320000, null],
            ['Busi NGK CPR9EA-9',          'Kelistrikan', 'NGK',      25000, ['Box', 10]],
            ['Busi Denso K20ES',           'Kelistrikan', 'Denso',    22000, ['Box', 10]],
            ['Kabel Koil NGK',             'Kelistrikan', 'NGK',      45000, null],
            ['Fuse 5A Set',                'Kelistrikan', 'Honda',     15000, ['Box', 50]],
            ['Lampu LED Headlamp 3014',    'Kelistrikan', 'Honda',     32000, null],
            ['Aki 12V 7Ah Titan',          'Kelistrikan', 'GS Astra', 380000, null],
            ['Busi NGK CR8E',              'Kelistrikan', 'NGK',      28000, ['Box', 10]],
            // ---- Suku Cadang (Filter) ----
            ['Filter Udara Beat FI',       'Suku Cadang', 'Honda',     42000, null],
            ['Filter Udara Vario 125',     'Suku Cadang', 'AHM',       42000, null],
            ['Filter Oli Yamaha',          'Suku Cadang', 'Yamaha',    35000, null],
            ['Filter Bensin Esemka',       'Suku Cadang', 'Yamalube',  38000, null],
            ['Gasket Blok Mesin',          'Suku Cadang', 'Honda',     55000, null],
            ['Piston Ring 4T 138cc',       'Suku Cadang', 'AHM',       90000, null],
            ['Gasket Valve Cover',         'Suku Cadang', 'Yamaha',    28000, null],
            ['Busi Cadar NGK',             'Suku Cadang', 'NGK',       18000, null],
        ];
    }

    /**
     * Service (jasa) catalog: [name, price_tier_1].
     */
    protected function services(): array
    {
        return [
            ['Jasa Ganti Oli',            20000],
            ['Jasa Servis Ringan',        75000],
            ['Jasa Servis Besar',        150000],
            ['Jasa Ganti Kampas Rem',     25000],
            ['Jasa Tambal Ban Tubeless',  20000],
            ['Jasa Setel Rantai',         15000],
        ];
    }

    /**
     * Resolve a category id by NAME; create it via POST /categories if absent.
     */
    protected function resolveCategory(DemoContext $ctx, string $name): int
    {
        if (isset($this->categories[$name])) {
            return $this->categories[$name];
        }

        $id = DB::table('categories')->where('name', $name)->value('id');
        if (!$id) {
            $ctx->as('admin');
            $resp = $ctx->post('/categories', ['name' => $name, 'description' => 'Master data demo']);
            $id = $resp['id'] ?? null;
        }

        return $this->categories[$name] = (int) $id;
    }

    /**
     * Resolve a brand id by NAME; create it via POST /brands if absent.
     */
    protected function resolveBrand(DemoContext $ctx, string $name): ?int
    {
        if (isset($this->brands[$name])) {
            return $this->brands[$name];
        }

        $id = DB::table('brands')->where('name', $name)->value('id');
        if (!$id) {
            $ctx->as('admin');
            $resp = $ctx->post('/brands', ['name' => $name]);
            $id = $resp['id'] ?? null;
        }

        return $this->brands[$name] = $id === null ? null : (int) $id;
    }

    /**
     * Resolve a unit id by NAME; create it via POST /units if absent.
     */
    protected function resolveUnit(DemoContext $ctx, string $name): int
    {
        if (isset($this->units[$name])) {
            return $this->units[$name];
        }

        $id = DB::table('units')->where('name', $name)->value('id');
        if (!$id) {
            $ctx->as('admin');
            $resp = $ctx->post('/units', ['name' => $name, 'abbreviation' => strtolower($name)]);
            $id = $resp['id'] ?? null;
        }

        return $this->units[$name] = (int) $id;
    }

    /**
     * A random EXISTING rack_location id (read-only query on rack_locations).
     */
    protected function randomRackId(): ?int
    {
        $id = DB::table('rack_locations')->inRandomOrder()->value('id');

        return $id === null ? null : (int) $id;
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