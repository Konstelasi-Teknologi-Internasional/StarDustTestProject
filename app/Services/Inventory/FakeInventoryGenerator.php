<?php

namespace App\Services\Inventory;

use App\Support\SkuGenerator;
use Faker\Factory as FakerFactory;
use StarDust\Write\EntryPayload;

class FakeInventoryGenerator
{
    /**
     * Hasilkan sekumpulan payload data dummy barang untuk pengujian bulk write.
     *
     * @return EntryPayload[]
     */
    public function generate(int $tenantId, int $modelId, int $warehouseId, string $warehouseCode, int $count): array
    {
        $faker = FakerFactory::create('id_ID');
        $categories = [
            'Elektronik', 'Aksesori', 'Peralatan Kantor', 'Bahan Konsumsi',
            'Perawatan', 'Power & Battery', 'Logistik', 'Hardware Gudang', 'Kabel & Adaptor',
        ];
        $sequenceByCategory = [];
        $payloads = [];

        for ($i = 0; $i < $count; $i++) {
            $category = $faker->randomElement($categories);
            $sequenceByCategory[$category] = ($sequenceByCategory[$category] ?? 0) + 1;

            $receivedAt = $faker->dateTimeBetween('-5 years', 'now')->format('Y-m-d H:i:s');
            $expiryDate = $faker->dateTimeBetween('-3 years', '+5 years')->format('Y-m-d H:i:s');

            $item = [
                'id_warehouse' => $warehouseId,
                'name' => ucfirst($faker->words(3, true)),
                'sku' => SkuGenerator::generate($category, $warehouseCode, $sequenceByCategory[$category]),
                'category' => $category,
                'quantity' => $faker->numberBetween(0, 200),
                'price' => $faker->numberBetween(15, 25000) * 1000,
                'unit' => $faker->randomElement(['Pcs', 'Unit', 'Box', 'Botol', 'Bungkus', 'Karton', 'Set']),
                'supplier' => $faker->company(),
                'location' => 'Rak '.strtoupper($faker->lexify('?')).'-'.$faker->numberBetween(1, 20),
                'min_stock' => $faker->numberBetween(2, 20),
                'weight_kg' => $faker->randomFloat(2, 0.1, 45.0),
                'volume_cbm' => $faker->randomFloat(3, 0.001, 1.5),
                'received_at' => $receivedAt,
                'expiry_date' => $expiryDate,
                'description' => $faker->sentence(6),
            ];

            if ($faker->boolean(40)) {
                $item['batch_number'] = 'BATCH-'.$faker->numerify('####-##');
            }

            if ($faker->boolean(40)) {
                $item['serial_number'] = strtoupper($faker->bothify('SN-####-???'));
            }

            if ($faker->boolean(50)) {
                $item['warranty_months'] = $faker->randomElement([6, 12, 24, 36]);
            }

            $payloads[] = new EntryPayload(tenantId: $tenantId, modelId: $modelId, fields: $item);
        }

        return $payloads;
    }
}
