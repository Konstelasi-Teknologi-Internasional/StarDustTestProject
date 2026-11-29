# Urutan onboarding tenant agar model satu page

Dokumen ini untuk contributor yang mengubah `TenantProvisioner`. Isinya urutan onboarding yang mengurangi kerja index pada setiap write `barang`, dan kode untuk menerapkannya di class itu.

## Masalahnya

Setiap field filterable memegang satu slot column di salah satu page table (`entry_slots_page_N`), dan slot column itu tidak bisa dipakai tenant lain. `provision()` sekarang mendaftarkan satu model lalu langsung reserve slot-nya. Reserve mengambil slot bebas tertua dari tipe yang dibutuhkan, di page mana pun. Tiga tenant pertama di engine memberi baris ini di `stardust_slot_assignments`:

| page_id | slot_column | status | Dipegang oleh |
| :-- | :-- | :-- | :-- |
| 1 | `i_dt_01` | `assigned` | tenant 1, `barang.received_at` |
| 1 | `i_dt_03` | `assigned` | tenant 2, `barang.received_at` |
| 2 | `i_int_01` | `assigned` | tenant 2, `barang.id_warehouse` |
| 2 | `i_dt_03` | `free` | belum dipegang siapa pun |

Tenant 2 mengambil sisa kolom `datetime` di page 1 milik tenant 1, sedangkan kolom `int`-nya tidak muat di sana dan pindah ke page 2. Satu write `barang` oleh tenant 2 jadi menyentuh dua page table, dan di tiap page menambah satu entry ke setiap index slot, terisi maupun `NULL`. Cell kosong sendiri hampir tidak memakan ruang. Yang mahal adalah entry index itu.

Pada 100 tenant, write `barang` untuk tenant kedua dan seterusnya menyentuh 2 page dan menulis 42 entry index. Dengan urutan di bawah, 1 page dan 21 entry. Pada 40.000 entry, read tenant kecil juga 5 sampai 10% lebih cepat.

## Urutannya

1. Daftarkan semua model tenant dulu, tanpa reserve. Di `0.3.0-alpha.2` yang terpasang sekarang, `createModel()` tidak reserve sendiri, jadi cukup menunda `reserve()`. Versi StarDust yang punya `Config::$reserveSlotAtRegistration` mereserve saat registrasi secara default, jadi saat upgrade, set `reserveSlotAtRegistration: false` pada `new Config(...)` di `StarDustServiceProvider`.
2. Panggil `$stardust->tick(30)` sampai `stopReason` bernilai `TickStopReason::IDLE`. Watcher lalu melihat seluruh kebutuhan tenant dan menyediakan page-nya.
3. Reserve field filterable. Mulai dari model dengan field terbanyak, dan di tiap model mulai dari tipe yang slot bebas tertuanya ada di page terbaru. Affinity di engine lalu menarik field lain dari model itu ke page yang sama.

Langkah 1 dan 2 mencegah reserve memakan sisa kolom di page tenant lain. Langkah 3 menentukan page mana yang dipakai lebih dulu.

## Kodenya

Ganti `provision()` dan hapus `reserveFilterableSlots()` di `app/Support/TenantProvisioner.php`, lalu tambahkan tiga method di bawahnya. `warehouseFields()` dan `itemFields()` tidak berubah, dan class membutuhkan `use StarDust\Daemon\TickStopReason;`. Kode ini dicoba terhadap engine dengan 20 tenant. Hasilnya 20 page, setiap model di satu page, dan `provision()` aman dipanggil ulang untuk tenant yang sudah ada.

```php
    public function provision(int $tenantId): array
    {
        $existing = collect($this->stardust->listModels($tenantId));
        $ids = [];
        $registered = [];

        $definitions = [
            config('stardust.warehouse_model_name', 'gudang') => $this->warehouseFields(),
            config('stardust.item_model_name', 'barang') => $this->itemFields(),
        ];

        // Langkah 1: daftarkan semua model dulu, tanpa reserve slot.
        foreach ($definitions as $name => $fields) {
            $found = $existing->firstWhere('name', $name);

            if ($found) {
                $ids[$name] = $found->modelId;

                continue;
            }

            $summary = $this->stardust->schemaBuilder()->createModel($tenantId, $name, $fields);
            $ids[$name] = $summary->modelId;
            $registered[] = [$summary, $fields];
        }

        if ($registered === []) {
            return $ids;
        }

        // Langkah 2: beri Watcher kesempatan menyediakan page untuk seluruh kebutuhan tenant.
        $this->settle();

        // Langkah 3: reserve, model dengan field filterable terbanyak lebih dulu.
        usort($registered, fn ($a, $b) => $this->filterableCount($b[1]) <=> $this->filterableCount($a[1]));

        $reserver = new SlotReserver(
            $this->stardust->pdo(),
            $this->stardust->config()->clock,
            $this->stardust->logger()
        );

        foreach ($registered as [$summary, $fields]) {
            $this->reserveFromNewestPage($reserver, $summary, $fields);
        }

        return $ids;
    }

    private function settle(): void
    {
        for ($i = 0; $i < 20; $i++) {
            if ($this->stardust->tick(30)->stopReason === TickStopReason::IDLE) {
                return;
            }
        }

        throw new \RuntimeException('Watcher belum selesai menyediakan page.');
    }

    private function filterableCount(array $fields): int
    {
        return count(array_filter($fields, fn ($field) => $field->isFilterable));
    }

    private function reserveFromNewestPage(SlotReserver $reserver, $modelSummary, array $fields): void
    {
        // Untuk tiap family slot: page tertua yang masih punya slot bebas.
        $oldestFree = $this->stardust->pdo()
            ->query("SELECT slot_type, MIN(page_id) FROM stardust_slot_assignments WHERE status = 'free' GROUP BY slot_type")
            ->fetchAll(\PDO::FETCH_KEY_PAIR);

        $family = fn ($field) => SlotReserver::DECLARED_TYPE_TO_SLOT_TYPE[$field->declaredType];

        $filterable = array_values(array_filter($fields, fn ($field) => $field->isFilterable));

        // Mulai dari family yang slot bebas tertuanya ada di page terbaru. Affinity
        // lalu menarik field lain dari model ini ke page yang sama.
        usort($filterable, fn ($a, $b) => ($oldestFree[$family($b)] ?? PHP_INT_MAX) <=> ($oldestFree[$family($a)] ?? PHP_INT_MAX));

        foreach ($filterable as $field) {
            $fieldId = $modelSummary->fieldId($field->name);

            for ($try = 0; $reserver->reserve($fieldId) === null; $try++) {
                if ($try === 20) {
                    throw new \RuntimeException("Tidak ada slot bebas untuk field {$field->name}.");
                }
                $this->stardust->tick(30);
            }
        }
    }
```

Dua hal berubah dari kode lama. Kode lama menelan semua exception di `reserveFilterableSlots()`. Versi ini melempar kalau slot tetap tidak ada setelah beberapa tick, sehingga `CompanyController::store()` menghapus company dan menampilkan pesan, dan tidak menyisakan tenant tanpa slot. Kalau perilaku lama lebih disukai, bungkus pemanggilan `reserve()` dengan `try` dan `catch`. Perubahan kedua, `provision()` sekarang menjalankan `tick()`.

## Yang perlu diputuskan dan yang belum diukur

- `tick()` untuk command, cron, atau queued job, dan bukan untuk request web. `CompanyController::store()` memanggil `provision()` di dalam request, jadi versi ini tidak bisa ditaruh di sana apa adanya. Pindahkan pemanggilannya ke queued job atau command. Yang sudah diukur hanya onboarding oleh proses yang memanggil `tick()` sendiri, dengan Watcher, Reconciler, dan Liberator berjalan. Onboarding dari request web tidak diukur.
- Saat daemon berjalan, dua tenant pertama dari 20 terbelah di dua page, karena tiga page pertama punya 4, 4, dan 6 kolom text, bukan 7. Penyebabnya kemungkinan Watcher menyediakan page di antara dua pendaftaran model, tetapi tidak ditelusuri. Itu tidak terulang pada 18 tenant berikutnya.
- Custom field yang ditambahkan setelah onboarding lewat `CustomFieldController` bisa menambah page. Pada satu percobaan, page tenant tidak punya slot text bebas, sehingga Watcher menyediakan page baru dan model tenant itu menyebar ke tiga page. Satu write lalu menyentuh sekitar 59 entry index, bukan 21. Belum ada cara menghindarinya.
- Tenant yang sudah ada tetap memakai layout lama. Tidak ada migrasi.
