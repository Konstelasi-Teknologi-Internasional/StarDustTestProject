<?php

namespace App\Services\Inventory;

use App\Support\TenantEntryStore;

class StockMovementService
{
    public function __construct(
        private readonly TenantEntryStore $entryStore
    ) {}

    /**
     * Tambah stok barang (Stock In).
     *
     * @return array{success: bool, message: string, itemName?: string, newQty?: int}
     */
    public function stockIn(int $tenantId, int $entryId, int $amount): array
    {
        $amount = max(1, $amount);
        $entry = $this->entryStore->get($tenantId, $entryId);

        if (! $entry) {
            return [
                'success' => false,
                'message' => 'Barang tidak ditemukan di StarDust.',
            ];
        }

        $fields = $entry->fields;
        $currentQty = (int) ($fields['quantity'] ?? 0);
        $newQty = $currentQty + $amount;
        $fields['quantity'] = $newQty;

        $this->entryStore->updateEntry($tenantId, $entryId, $fields);

        $name = $fields['name'] ?? 'Barang';

        return [
            'success' => true,
            'message' => "Stok barang '{$name}' berhasil ditambah (+{$amount}) di StarDust Engine!",
            'itemName' => $name,
            'newQty' => $newQty,
        ];
    }

    /**
     * Kurangi stok barang (Stock Out).
     *
     * @return array{success: bool, message: string, itemName?: string, newQty?: int, currentQty?: int}
     */
    public function stockOut(int $tenantId, int $entryId, int $amount): array
    {
        $amount = max(1, $amount);
        $entry = $this->entryStore->get($tenantId, $entryId);

        if (! $entry) {
            return [
                'success' => false,
                'message' => 'Barang tidak ditemukan di StarDust.',
            ];
        }

        $fields = $entry->fields;
        $currentQty = (int) ($fields['quantity'] ?? 0);

        if ($currentQty < $amount) {
            return [
                'success' => false,
                'message' => "Stok tidak mencukupi! Stok saat ini: {$currentQty}",
                'currentQty' => $currentQty,
            ];
        }

        $newQty = $currentQty - $amount;
        $fields['quantity'] = $newQty;

        $this->entryStore->updateEntry($tenantId, $entryId, $fields);

        $name = $fields['name'] ?? 'Barang';

        return [
            'success' => true,
            'message' => "Stok barang '{$name}' berhasil dikurangi (-{$amount}) di StarDust Engine!",
            'itemName' => $name,
            'newQty' => $newQty,
        ];
    }
}
