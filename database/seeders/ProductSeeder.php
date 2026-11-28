<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Brand;
use App\Models\MotorcycleType;
use App\Models\Product;
use App\Models\RackLocation;
use App\Models\Unit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $pcs = Unit::where('name', 'Pcs')->first();
        $oli = Category::where('name', 'Oli Mesin')->first();
        $rem = Category::where('name', 'Kampas Rem')->first();
        $transmisi = Category::where('name', 'Transmisi & Rantai')->first();
        $elektrik = Category::where('name', 'Kelistrikan')->first();
        $ban = Category::where('name', 'Ban & Velg')->first();
        $suku = Category::where('name', 'Suku Cadang')->first();

        $rakA1 = RackLocation::where('code', 'Rak A-1')->first();
        $rakA2 = RackLocation::where('code', 'Rak A-2')->first();
        $rakB1 = RackLocation::where('code', 'Rak B-1')->first();
        $rakC1 = RackLocation::where('code', 'Rak C-1')->first();

        $shell = Brand::where('name', 'Shell')->first();
        $honda = Brand::where('name', 'Honda')->first();
        $gs = Brand::where('name', 'GS Astra')->first();
        $pirelli = Brand::where('name', 'Pirelli')->first();

        $motorVario125 = MotorcycleType::where('name', 'Honda Vario 125')->first();
        $motorVario150 = MotorcycleType::where('name', 'Honda Vario 150')->first();
        $motorBeat = MotorcycleType::where('name', 'Honda Beat')->first();
        $motorTiger = MotorcycleType::where('name', 'Honda Tiger')->first();
        $motorGL = MotorcycleType::where('name', 'Honda GL Pro')->first();
        $motorNMax = MotorcycleType::where('name', 'Yamaha NMax')->first();
        $motorMio = MotorcycleType::where('name', 'Yamaha Mio')->first();
        $motorPCX = MotorcycleType::where('name', 'Honda PCX 150')->first();

        $products = [
            [
                'sku' => 'SKU-SHELL-01',
                'name' => 'Oli Shell Advance 10W-40',
                'category_id' => $oli->id,
                'brand_id' => $shell->id,
                'base_unit_id' => $pcs->id,
                'rack_location_id' => $rakA1?->id,
                'product_type' => 'product',
                'price_tier_1' => 165000,
                'price_tier_2' => 155000,
                'price_tier_3' => 145000,
                'price_tier_4' => 135000,
                'min_stock_threshold' => 2,
                'is_flagged_for_alert' => true,
                'hpp_encrypted' => Crypt::encryptString('120000'),
                'notes' => 'Oli Shell Advance untuk motor matic',
                'image_path' => 'https://images.unsplash.com/photo-1619642751034-765dfdf7c58e?auto=format&fit=crop&w=300&q=80',
                'search_text' => 'Oli Shell Advance 10W-40 SKU-SHELL-01 Shell Oli Mesin 88012345 oli shell pelumas shell',
                'barcodes' => ['88012345'],
                'aliases' => ['oli shell', 'pelumas shell'],
                'motorcycle_type_ids' => [$motorVario125->id, $motorBeat->id],
            ],
            [
                'sku' => 'SKU-HON-PAD01',
                'name' => 'Brake Pad Honda Vario Depan',
                'category_id' => $rem->id,
                'brand_id' => $honda->id,
                'base_unit_id' => $pcs->id,
                'rack_location_id' => $rakA2?->id,
                'product_type' => 'product',
                'price_tier_1' => 55000,
                'price_tier_2' => 50000,
                'price_tier_3' => 45000,
                'price_tier_4' => 40000,
                'min_stock_threshold' => 2,
                'is_flagged_for_alert' => true,
                'hpp_encrypted' => Crypt::encryptString('35000'),
                'notes' => 'Kampas rem depan bawaan Honda Vario',
                'image_path' => 'https://images.unsplash.com/photo-1486006920555-c77dce18193b?auto=format&fit=crop&w=300&q=80',
                'search_text' => 'Brake Pad Honda Vario Depan SKU-HON-PAD01 Honda Kampas Rem 88056789 rem vario kampas rem depan',
                'barcodes' => ['88056789'],
                'aliases' => ['rem vario', 'kampas rem depan'],
                'motorcycle_type_ids' => [$motorVario125->id, $motorVario150->id],
            ],
            [
                'sku' => 'SKU-HON-RNT01',
                'name' => 'Rantai Motor Honda Tiger',
                'category_id' => $transmisi->id,
                'brand_id' => $honda->id,
                'base_unit_id' => $pcs->id,
                'rack_location_id' => $rakC1?->id,
                'product_type' => 'product',
                'price_tier_1' => 285000,
                'price_tier_2' => 270000,
                'price_tier_3' => 255000,
                'price_tier_4' => 240000,
                'min_stock_threshold' => 1,
                'is_flagged_for_alert' => true,
                'hpp_encrypted' => Crypt::encryptString('200000'),
                'notes' => 'Rantai standar Honda Tiger / GL Pro',
                'image_path' => 'https://images.unsplash.com/photo-1558981806-ec527fa84c39?auto=format&fit=crop&w=300&q=80',
                'search_text' => 'Rantai Motor Honda Tiger SKU-HON-RNT01 Honda Transmisi & Rantai 88022334 rantai tiger chain tiger',
                'barcodes' => ['88022334'],
                'aliases' => ['rantai tiger', 'chain tiger'],
                'motorcycle_type_ids' => [$motorTiger->id, $motorGL->id],
            ],
            [
                'sku' => 'SKU-GS-ASTRA01',
                'name' => 'Aki GS Astra Dry MF',
                'category_id' => $elektrik->id,
                'brand_id' => $gs->id,
                'base_unit_id' => $pcs->id,
                'rack_location_id' => $rakB1?->id,
                'product_type' => 'product',
                'price_tier_1' => 285000,
                'price_tier_2' => 270000,
                'price_tier_3' => 255000,
                'price_tier_4' => 240000,
                'min_stock_threshold' => 1,
                'is_flagged_for_alert' => true,
                'hpp_encrypted' => Crypt::encryptString('220000'),
                'notes' => 'Aki kering maintenance-free untuk motor matic besar',
                'image_path' => 'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=300&q=80',
                'search_text' => 'Aki GS Astra Dry MF SKU-GS-ASTRA01 GS Astra Kelistrikan 88077889 aki gs aki kering nmax',
                'barcodes' => ['88077889'],
                'aliases' => ['aki gs', 'aki kering nmax'],
                'motorcycle_type_ids' => [$motorNMax->id, $motorPCX->id],
            ],
            [
                'sku' => 'SKU-PIR-Rosso01',
                'name' => 'Ban Pirelli Diablo Rosso 90/80',
                'category_id' => $ban->id,
                'brand_id' => $pirelli->id,
                'base_unit_id' => $pcs->id,
                'rack_location_id' => $rakB1?->id,
                'product_type' => 'product',
                'price_tier_1' => 340000,
                'price_tier_2' => 320000,
                'price_tier_3' => 300000,
                'price_tier_4' => 280000,
                'min_stock_threshold' => 2,
                'is_flagged_for_alert' => true,
                'hpp_encrypted' => Crypt::encryptString('260000'),
                'notes' => 'Ban balap Diablo Rosso, cocok untuk motor bebek / matic',
                'image_path' => 'https://images.unsplash.com/photo-1578844251758-2f71da64c96f?auto=format&fit=crop&w=300&q=80',
                'search_text' => 'Ban Pirelli Diablo Rosso 90/80 SKU-PIR-Rosso01 Pirelli Ban & Velg 88099887 ban pirelli ban balap rosso',
                'barcodes' => ['88099887'],
                'aliases' => ['ban pirelli', 'ban balap rosso'],
                'motorcycle_type_ids' => [$motorVario150->id, $motorMio->id, $motorBeat->id],
            ],
            [
                'sku' => 'SKU-HON-FLT01',
                'name' => 'Filter Udara Honda Genuine',
                'category_id' => $suku->id,
                'brand_id' => $honda->id,
                'base_unit_id' => $pcs->id,
                'rack_location_id' => $rakA2?->id,
                'product_type' => 'product',
                'price_tier_1' => 45000,
                'price_tier_2' => 40000,
                'price_tier_3' => 36000,
                'price_tier_4' => 32000,
                'min_stock_threshold' => 3,
                'is_flagged_for_alert' => true,
                'hpp_encrypted' => Crypt::encryptString('28000'),
                'notes' => 'Filter udara original Honda Genuine Parts',
                'image_path' => 'https://images.unsplash.com/photo-1581092160607-ee22621dd758?auto=format&fit=crop&w=300&q=80',
                'search_text' => 'Filter Udara Honda Genuine SKU-HON-FLT01 Honda Suku Cadang 88044556 saringan udara filter vario',
                'barcodes' => ['88044556'],
                'aliases' => ['saringan udara', 'filter vario'],
                'motorcycle_type_ids' => [$motorVario150->id, $motorPCX->id],
            ],
        ];

        foreach ($products as $data) {
            $barcodes = $data['barcodes'] ?? [];
            $aliases = $data['aliases'] ?? [];
            $motorcycleTypeIds = $data['motorcycle_type_ids'] ?? [];

            unset($data['barcodes'], $data['aliases'], $data['motorcycle_type_ids']);

            $product = Product::updateOrCreate(
                ['sku' => $data['sku']],
                $data
            );

            // Sync barcodes
            foreach ($barcodes as $barcode) {
                $product->barcodes()->updateOrCreate(['barcode' => $barcode]);
            }

            // Sync aliases
            foreach ($aliases as $alias) {
                $product->aliases()->updateOrCreate(['alias' => $alias]);
            }

            // Sync motorcycle types
            if (!empty($motorcycleTypeIds)) {
                $product->motorcycleTypes()->sync($motorcycleTypeIds);
            }
        }
    }
}
