<?php

namespace App\Support;

use App\Models\CustomFieldDefinition;
use StarDust\Schema\FieldDefinition;
use StarDust\Slot\SlotReserver;
use StarDust\StarDust;

class TenantProvisioner
{
    public function __construct(private readonly StarDust $stardust) {}

    /**
     * Daftarkan model gudang & barang untuk satu tenant (idempotent)
     * dan pastikan seluruh field filterable memiliki slot di StarDust.
     *
     * @return array<string,int> [nama_model => modelId]
     */
    public function provision(int $tenantId): array
    {
        $existing = collect($this->stardust->listModels($tenantId));
        $ids = [];

        $definitions = [
            config('stardust.warehouse_model_name', 'gudang') => $this->warehouseFields(),
            config('stardust.item_model_name', 'barang') => $this->itemFields(),
        ];

        foreach ($definitions as $name => $fields) {
            $found = $existing->firstWhere('name', $name);

            if ($found) {
                $modelId = $found->modelId;
            } else {
                $summary = $this->stardust->schemaBuilder()->createModel($tenantId, $name, $fields);
                $modelId = $summary->modelId;
            }

            $this->ensureModelSlots($tenantId, $modelId);
            $ids[$name] = $modelId;
        }

        return $ids;
    }

    /**
     * Pastikan seluruh field filterable milik model sudah ter-assign ke slot.
     * Jika kapasitas page yang ada penuh, panggil Watcher StarDust untuk
     * membuat page baru lalu ulangi reservasi lewat SlotReserver.
     */
    public function ensureModelSlots(int $tenantId, int $modelId): void
    {
        $description = $this->stardust->describeModel($tenantId, $modelId);
        if (! $description) {
            return;
        }

        $unmapped = array_values(array_filter(
            $description->fields,
            static fn ($field): bool => $field->isFilterable && ! $field->isIndexed
        ));

        if ($unmapped === []) {
            return;
        }

        $reserver = new SlotReserver(
            $this->stardust->pdo(),
            $this->stardust->config()->clock,
            $this->stardust->logger()
        );

        $needsProvision = [];
        foreach ($unmapped as $fieldDesc) {
            $assignment = $reserver->reserve($fieldDesc->fieldId);
            if ($assignment === null) {
                $needsProvision[] = $fieldDesc;
            }
        }

        if ($needsProvision !== []) {
            $this->stardust->watcher()->tick();

            foreach ($needsProvision as $fieldDesc) {
                $reserver->reserve($fieldDesc->fieldId);
            }
        }
    }

    private function warehouseFields(): array
    {
        return [
            new FieldDefinition('name', 'string', isFilterable: true),
            new FieldDefinition('code', 'string', isFilterable: true),
            new FieldDefinition('location', 'string', isFilterable: false),
            new FieldDefinition('manager', 'string', isFilterable: false),
        ];
    }

    private function itemFields(): array
    {
        $fields = [
            new FieldDefinition('id_warehouse', 'int', isFilterable: true),
            new FieldDefinition('name', 'string', isFilterable: true),
            new FieldDefinition('sku', 'string', isFilterable: true),
            new FieldDefinition('category', 'string', isFilterable: true),
            new FieldDefinition('quantity', 'int', isFilterable: true),
            new FieldDefinition('price', 'int', isFilterable: true),
            new FieldDefinition('unit', 'string', isFilterable: false),
            new FieldDefinition('supplier', 'string', isFilterable: true),
            new FieldDefinition('location', 'string', isFilterable: true),
            new FieldDefinition('min_stock', 'int', isFilterable: true),
            new FieldDefinition('weight_kg', 'numeric', isFilterable: true),
            new FieldDefinition('volume_cbm', 'numeric', isFilterable: true),
            new FieldDefinition('received_at', 'datetime', isFilterable: true),
            new FieldDefinition('expiry_date', 'datetime', isFilterable: true),
            new FieldDefinition('description', 'string', isFilterable: false),
            new FieldDefinition('batch_number', 'string', isFilterable: false),
            new FieldDefinition('warranty_months', 'int', isFilterable: false),
            new FieldDefinition('serial_number', 'string', isFilterable: false),
        ];

        try {
            foreach (CustomFieldDefinition::all() as $cdef) {
                $declaredType = match (strtolower(trim($cdef->type))) {
                    'number', 'numeric', 'float', 'double' => 'numeric',
                    'integer', 'int', 'boolean', 'bool' => 'int',
                    'date', 'datetime' => 'datetime',
                    default => 'string',
                };
                $fields[] = new FieldDefinition($cdef->name, $declaredType, isFilterable: true);
            }
        } catch (\Throwable) {
            // tabel custom field belum ada
        }

        return $fields;
    }
}
