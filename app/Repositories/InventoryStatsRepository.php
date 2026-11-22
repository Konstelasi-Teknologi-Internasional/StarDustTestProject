<?php

namespace App\Repositories;

use Illuminate\Support\Facades\DB;

class InventoryStatsRepository
{
    /**
     * Hitung statistik agregat (total item, total stok, total nilai, barang menipis)
     * serta daftar kategori unik untuk tenant dan gudang tertentu.
     *
     * @return array{stats: array{total_items: int, total_stock: int, total_value: int, low_stock_count: int}, categories: string[]}
     */
    public function getWarehouseStats(int $tenantId, int $modelId, ?int $warehouseId = null): array
    {
        $statsQuery = DB::table('entry_data')
            ->where('tenant_id', $tenantId)
            ->where('model_id', $modelId)
            ->whereNull('deleted_at');

        if ($warehouseId !== null) {
            $statsQuery->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(fields, '$.id_warehouse')) = ?", [(string) $warehouseId]);
        }

        $allRows = $statsQuery->get(['fields']);

        $totalItems = $allRows->count();
        $totalStock = 0;
        $totalValue = 0;
        $lowStockCount = 0;
        $categoryMap = [];

        foreach ($allRows as $r) {
            $fields = json_decode($r->fields, true) ?? [];
            $qty = (int) ($fields['quantity'] ?? 0);
            $price = (int) ($fields['price'] ?? 0);
            $minStock = (int) ($fields['min_stock'] ?? 0);

            if (! empty($fields['category'])) {
                $categoryMap[$fields['category']] = true;
            }

            $totalStock += $qty;
            $totalValue += ($qty * $price);
            if ($qty <= $minStock) {
                $lowStockCount++;
            }
        }

        $categories = array_keys($categoryMap);
        sort($categories);

        return [
            'stats' => [
                'total_items' => $totalItems,
                'total_stock' => $totalStock,
                'total_value' => $totalValue,
                'low_stock_count' => $lowStockCount,
            ],
            'categories' => $categories,
        ];
    }
}
