<?php

namespace App\Repositories;

use App\Models\User;
use App\Support\TenantEntryStore;
use App\Support\TenantProvisioner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use StarDust\StarDust;

class WarehouseRepository
{
    public function __construct(
        private readonly StarDust $stardust,
        private readonly TenantEntryStore $entryStore,
    ) {}

    /**
     * Dapatkan model ID gudang untuk tenant tertentu dari StarDust Engine.
     */
    public function getModelId(int $tenantId): ?int
    {
        $models = $this->stardust->listModels($tenantId);
        $gudangModel = collect($models)->firstWhere('name', config('stardust.warehouse_model_name', 'gudang'));

        if (! $gudangModel) {
            try {
                app(TenantProvisioner::class)->provision($tenantId);
                $models = $this->stardust->listModels($tenantId);
                $gudangModel = collect($models)->firstWhere('name', config('stardust.warehouse_model_name', 'gudang'));
            } catch (\Throwable) {
                // Ignore jika gagal provision
            }
        }

        return $gudangModel?->modelId;
    }

    /**
     * Ambil seluruh daftar gudang milik suatu tenant.
     *
     * @return Collection<int, object>
     */
    public function listForTenant(int $tenantId, int $pageSize = 200): Collection
    {
        $modelId = $this->getModelId($tenantId);

        if (! $modelId) {
            return collect();
        }

        return $this->entryStore->read($tenantId, $modelId, $pageSize);
    }

    /**
     * Cari detail gudang tertentu dalam tenant.
     */
    public function findInTenant(int $tenantId, int $warehouseId): ?object
    {
        return $this->listForTenant($tenantId)->firstWhere('id', $warehouseId);
    }

    /**
     * Ambil daftar gudang yang diizinkan untuk diakses oleh user tertentu.
     * Jika user warehouse-scoped (Admin Gudang / Staff Gudang), hanya gudang yang ditugaskan.
     * Jika user Admin Platform / Admin Perusahaan, seluruh gudang tenant dikembalikan.
     *
     * @return Collection<int, object>
     */
    public function listForUser(User $user, int $tenantId): Collection
    {
        $warehouses = $this->listForTenant($tenantId);

        if ($user->isWarehouseScoped()) {
            $assignedWhIds = DB::table('warehouse_staff')
                ->where('user_id', $user->id)
                ->pluck('warehouse_id')
                ->map(fn ($id) => (int) $id)
                ->toArray();

            if (empty($assignedWhIds) && $user->id_warehouse) {
                $assignedWhIds = [(int) $user->id_warehouse];
            }

            return $warehouses->whereIn('id', $assignedWhIds)->values();
        }

        return $warehouses;
    }
}
