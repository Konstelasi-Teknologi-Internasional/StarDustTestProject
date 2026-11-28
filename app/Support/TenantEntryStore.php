<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use StarDust\Read\EntryQuery;
use StarDust\StarDust;
use StarDust\Write\EntryPayload;
use Throwable;

/**
 * Thin wrapper di atas StarDust untuk operasi read/write entry.
 *
 * Jalur utama selalu lewat StarDust:
 *   - write()       → ensureModelSlots() + StarDust::write() → entry_data (JSON) + entry_slots_page_N
 *   - updateEntry() → StarDust::updateEntry()                → entry_data (JSON) + entry_slots_page_N
 *   - read()        → StarDust::read()                       → BoundedFetch (slot + JSON fallback)
 *   - get()         → StarDust::get()                        → single entry
 *
 * Fallback ke query langsung entry_data hanya saat StarDust melempar exception
 * (misalnya model belum punya slot sama sekali sehingga BoundedFetch gagal).
 */
class TenantEntryStore
{
    public function __construct(
        private readonly StarDust $stardust,
        private readonly TenantProvisioner $provisioner,
    ) {}

    /**
     * Tulis entry baru ke StarDust.
     * Memastikan slot tersedia terlebih dahulu agar data langsung masuk ke
     * entry_data (JSON) dan entry_slots_page_N.
     *
     * @param  array<string, mixed>  $fields
     */
    public function write(int $tenantId, int $modelId, array $fields): int
    {
        $this->provisioner->ensureModelSlots($tenantId, $modelId);

        $result = $this->stardust->write(new EntryPayload(
            tenantId: $tenantId,
            modelId: $modelId,
            fields: $fields,
        ));

        if ($result->enqueuedForBackfill) {
            $this->stardust->watcher()->tick();
            $this->stardust->reconciler()->tickRound();
        }

        return $result->entryId;
    }

    /**
     * Perbarui entry yang sudah ada di StarDust.
     * StarDust memperbarui entry_data (JSON) dan kolom slot yang relevan.
     *
     * @param  array<string, mixed>  $fields
     */
    public function updateEntry(int $tenantId, int $entryId, array $fields): void
    {
        $this->stardust->updateEntry($tenantId, $entryId, $fields);
    }

    /**
     * Ambil satu entry dari StarDust berdasarkan entry ID.
     * Fallback ke entry_data JSON jika StarDust gagal.
     */
    public function get(int $tenantId, int $entryId): ?object
    {
        try {
            return $this->stardust->get($tenantId, $entryId);
        } catch (Throwable) {
            return $this->getFromJson($tenantId, $entryId);
        }
    }

    /**
     * Baca daftar entry untuk satu model dan tenant lewat StarDust read API.
     *
     * StarDust menggunakan BoundedFetch yang LEFT JOIN antara entry_data dan
     * entry_slots_page_N, sehingga data selalu muncul meski slot belum assigned.
     *
     * Fallback ke query langsung entry_data JSON hanya jika StarDust melempar exception.
     *
     * @return Collection<int, object>
     */
    public function read(int $tenantId, int $modelId, int $pageSize = 200): Collection
    {
        try {
            $page = $this->stardust->read(new EntryQuery(
                tenantId: $tenantId,
                modelId: $modelId,
                pageSize: min($pageSize, EntryQuery::MAX_PAGE_SIZE),
            ));

            return collect($page->rows)->map(function ($row) {
                return (object) array_merge(['id' => $row->id], $row->fields);
            });
        } catch (Throwable) {
            return $this->readFromJson($tenantId, $modelId, $pageSize);
        }
    }

    /**
     * Fallback: baca langsung dari entry_data JSON jika StarDust tidak bisa dipakai.
     *
     * @return Collection<int, object>
     */
    private function readFromJson(int $tenantId, int $modelId, int $pageSize): Collection
    {
        return DB::table('entry_data')
            ->where('tenant_id', $tenantId)
            ->where('model_id', $modelId)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->limit($pageSize)
            ->get()
            ->map(function ($row) {
                $fields = json_decode((string) $row->fields, true) ?? [];

                return (object) array_merge(['id' => (int) $row->id], $fields);
            });
    }

    /**
     * Fallback: ambil satu entry langsung dari entry_data JSON.
     */
    private function getFromJson(int $tenantId, int $entryId): ?object
    {
        $row = DB::table('entry_data')
            ->where('id', $entryId)
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->first();

        if (! $row) {
            return null;
        }

        $fields = json_decode((string) $row->fields, true) ?? [];

        return (object) [
            'id' => (int) $row->id,
            'tenantId' => (int) $row->tenant_id,
            'modelId' => (int) $row->model_id,
            'fields' => $fields,
        ];
    }
}
