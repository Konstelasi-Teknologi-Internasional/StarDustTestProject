<?php

namespace App\Http\Controllers;

use App\Repositories\InventoryStatsRepository;
use App\Repositories\WarehouseRepository;
use App\Services\Inventory\CustomFieldManager;
use App\Services\Inventory\FakeInventoryGenerator;
use App\Services\Inventory\StockMovementService;
use App\Support\Tenant;
use App\Support\TenantEntryStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use StarDust\Exception\PayloadTooLargeException;
use StarDust\Filter\Ast\AndNode;
use StarDust\Filter\Ast\LeafNode;
use StarDust\Read\Cursor;
use StarDust\Read\EntryQuery;
use StarDust\Read\SortDirection;
use StarDust\Read\SortSpec;
use StarDust\StarDust;
use StarDust\Write\BulkIngestOptions;

class InventoryController extends Controller
{
    public function __construct(
        private readonly StarDust $stardust,
        private readonly WarehouseRepository $warehouseRepository,
        private readonly CustomFieldManager $customFieldManager,
        private readonly StockMovementService $stockMovementService,
        private readonly FakeInventoryGenerator $fakeInventoryGenerator,
        private readonly InventoryStatsRepository $statsRepository,
        private readonly TenantEntryStore $entryStore,
    ) {}

    private function tenantId(): int
    {
        return Tenant::id();
    }

    private function modelId(int $tenantId, string $modelName): int
    {
        $models = $this->stardust->listModels($tenantId);
        $model = collect($models)->firstWhere('name', $modelName);

        if (! $model) {
            throw new \RuntimeException("Model StarDust '{$modelName}' tidak ditemukan untuk tenant {$tenantId}. Silakan jalankan `php artisan inventory:setup --seed` terlebih dahulu.");
        }

        return $model->modelId;
    }

    private function resolveContext(Request $request): array
    {
        $tenantId = $this->tenantId();
        $barangModelId = $this->modelId($tenantId, config('stardust.item_model_name', 'barang'));
        $user = Auth::user();

        $warehouses = $user
            ? $this->warehouseRepository->listForUser($user, $tenantId)
            : $this->warehouseRepository->listForTenant($tenantId);

        $requestedId = $request->input('warehouse', session('active_warehouse'));
        $warehouseId = $requestedId !== null ? (int) $requestedId : null;

        if ($warehouses->isEmpty()) {
            $activeWarehouse = null;
            $warehouseId = null;
        } elseif ($warehouseId !== null && $warehouses->pluck('id')->contains($warehouseId)) {
            $activeWarehouse = $warehouses->firstWhere('id', $warehouseId);
        } else {
            $activeWarehouse = $warehouses->first();
            $warehouseId = $activeWarehouse->id ?? null;
        }

        session(['active_warehouse' => $warehouseId]);

        return [$tenantId, $barangModelId, $warehouseId, $activeWarehouse, $warehouses];
    }

    /**
     * Display listing of inventory items from StarDust engine for active warehouse.
     */
    public function index(Request $request)
    {
        [$tenantId, $modelId, $warehouseId, $activeWarehouse, $warehouses] = $this->resolveContext($request);

        $user = Auth::user();
        $customFieldDefs = $this->customFieldManager->getScopedDefinitions($user);

        if ($user && $user->isWarehouseScoped() && $activeWarehouse === null) {
            return view('inventory.index', [
                'items' => collect(),
                'nextCursor' => null,
                'categories' => [],
                'stats' => [
                    'total_items' => 0,
                    'total_stock' => 0,
                    'total_value' => 0,
                    'low_stock_count' => 0,
                ],
                'currentSearch' => null,
                'currentCategory' => [],
                'currentLowStock' => false,
                'currentSort' => null,
                'currentDir' => null,
                'currentPerPage' => 20,
                'activeWarehouse' => null,
                'warehouses' => collect(),
                'warehouseId' => null,
                'customFieldDefs' => $customFieldDefs,
            ]);
        }

        $search = $request->input('search');
        $categoryInput = $request->input('category');
        $selectedCategories = [];
        if (is_array($categoryInput)) {
            $selectedCategories = array_values(array_filter($categoryInput));
        } elseif (! empty($categoryInput)) {
            $selectedCategories = [$categoryInput];
        }

        $lowStock = $request->boolean('low_stock');
        $cursor = $request->input('cursor');

        $perPage = (int) $request->input('per_page', 20);
        if ($perPage < 1) {
            $perPage = 20;
        } elseif ($perPage > 1000) {
            $perPage = 1000;
        }

        $sortBy = $request->input('sort');
        $sortDirInput = strtolower((string) $request->input('dir', 'asc'));
        $sortDirection = $sortDirInput === 'desc' ? SortDirection::Desc : SortDirection::Asc;

        $customFieldNames = $customFieldDefs->pluck('name')->toArray();
        $filterableFields = array_merge([
            'name', 'sku', 'category', 'quantity', 'price', 'location', 'supplier',
            'min_stock', 'weight_kg', 'volume_cbm', 'received_at', 'expiry_date',
            'id_warehouse', 'batch_number', 'serial_number', 'warranty_months',
        ], $customFieldNames);

        if (! empty($sortBy) && ! in_array($sortBy, $filterableFields, true)) {
            $filterableFields[] = Str::slug($sortBy, '_');
        }

        $sortSpec = null;
        if ($sortBy === 'id') {
            $sortSpec = SortSpec::byId($sortDirection);
        } elseif (in_array($sortBy, $filterableFields, true)) {
            $sortSpec = SortSpec::byField($sortBy, $sortDirection);
        }

        $filterNodes = [];

        if ($warehouseId !== null) {
            $filterNodes[] = LeafNode::local('id_warehouse', 'eq', $warehouseId);
        }

        if (! empty($selectedCategories)) {
            if (count($selectedCategories) === 1) {
                $filterNodes[] = LeafNode::local('category', 'eq', $selectedCategories[0]);
            } else {
                $filterNodes[] = LeafNode::local('category', 'in', $selectedCategories);
            }
        }

        if ($search) {
            $filterNodes[] = LeafNode::local('name', 'prefix', $search);
        }

        $filter = null;
        if (count($filterNodes) === 1) {
            $filter = $filterNodes[0];
        } elseif (count($filterNodes) > 1) {
            $filter = new AndNode($filterNodes);
        }

        // Bounded cursor-paginated read using StarDust engine
        $entryQuery = new EntryQuery(
            tenantId: $tenantId,
            modelId: $modelId,
            filter: $filter,
            pageSize: $perPage,
            cursor: $cursor ? new Cursor($cursor) : null,
            sort: $sortSpec
        );

        $nextCursor = null;
        try {
            $entryPage = $this->stardust->read($entryQuery);
            $items = collect($entryPage->rows)->map(function ($row) {
                return (object) array_merge(['id' => $row->id], $row->fields);
            });
            $nextCursor = $entryPage->nextCursor?->opaque;
        } catch (\Throwable $e) {
            $items = $this->entryStore->read($tenantId, $modelId, 500)
                ->filter(function ($item) use ($warehouseId, $search, $selectedCategories) {
                    if ($warehouseId && (int) ($item->id_warehouse ?? 0) !== (int) $warehouseId) {
                        return false;
                    }
                    if (! empty($selectedCategories) && ! in_array($item->category ?? '', $selectedCategories, true)) {
                        return false;
                    }
                    if ($search !== '') {
                        $haystack = strtolower(($item->name ?? '').' '.($item->sku ?? '').' '.($item->category ?? ''));
                        if (! str_contains($haystack, strtolower($search))) {
                            return false;
                        }
                    }

                    return true;
                })
                ->values();
        }

        // Ambil uncapped stats & category filter options via repository
        $statsData = $this->statsRepository->getWarehouseStats($tenantId, $modelId, $warehouseId);

        if ($lowStock) {
            $items = $items->filter(function ($item) {
                return isset($item->quantity, $item->min_stock) && (int) $item->quantity <= (int) $item->min_stock;
            });
        }

        return view('inventory.index', [
            'items' => $items,
            'nextCursor' => $nextCursor,
            'categories' => $statsData['categories'],
            'stats' => $statsData['stats'],
            'currentSearch' => $search,
            'currentCategory' => $selectedCategories,
            'currentLowStock' => $lowStock,
            'currentSort' => $sortBy,
            'currentDir' => $sortBy ? ($sortDirInput === 'desc' ? 'desc' : 'asc') : null,
            'currentPerPage' => $perPage,
            'activeWarehouse' => $activeWarehouse,
            'warehouses' => $warehouses,
            'warehouseId' => $warehouseId,
            'customFieldDefs' => $customFieldDefs,
        ]);
    }

    /**
     * Show form to create new item.
     */
    public function create(Request $request)
    {
        $user = Auth::user();
        if ($user && $user->isAdminPlatform()) {
            abort(403, 'Akses ditolak. Administrator Platform tidak mengelola inventaris barang.');
        }

        [$tenantId, $modelId, $warehouseId, $activeWarehouse, $warehouses] = $this->resolveContext($request);
        $customFieldDefs = $this->customFieldManager->getScopedDefinitions($user);

        return view('inventory.create', compact('activeWarehouse', 'warehouses', 'warehouseId', 'customFieldDefs'));
    }

    /**
     * Store a newly created item into StarDust engine.
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        if ($user && $user->isAdminPlatform()) {
            abort(403, 'Akses ditolak. Administrator Platform tidak mengelola inventaris barang.');
        }

        [$tenantId, $modelId, $warehouseId] = $this->resolveContext($request);

        $validated = $request->validate([
            'warehouse' => 'required|integer',
            'name' => 'required|string|max:255',
            'sku' => 'required|string|max:100',
            'category' => 'required|string|max:100',
            'quantity' => 'required|integer|min:0',
            'price' => 'required|integer|min:0',
            'unit' => 'required|string|max:50',
            'supplier' => 'required|string|max:255',
            'location' => 'required|string|max:100',
            'min_stock' => 'required|integer|min:0',
            'weight_kg' => 'nullable|numeric|min:0',
            'volume_cbm' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',

            // Dynamic schemaless custom attributes
            'batch_number' => 'nullable|string|max:100',
            'received_at' => 'nullable|date',
            'expiry_date' => 'nullable|date',
            'warranty_months' => 'nullable|integer|min:0',
            'serial_number' => 'nullable|string|max:100',
        ]);

        $idWarehouse = (int) $validated['warehouse'];
        unset($validated['warehouse']);

        $validated['quantity'] = (int) $validated['quantity'];
        $validated['price'] = (int) $validated['price'];
        $validated['min_stock'] = (int) $validated['min_stock'];

        if (isset($validated['weight_kg']) && $validated['weight_kg'] !== '') {
            $validated['weight_kg'] = (float) $validated['weight_kg'];
        }

        if (isset($validated['volume_cbm']) && $validated['volume_cbm'] !== '') {
            $validated['volume_cbm'] = (float) $validated['volume_cbm'];
        }

        if (isset($validated['warranty_months']) && $validated['warranty_months'] !== '') {
            $validated['warranty_months'] = (int) $validated['warranty_months'];
        }

        if (! empty($validated['received_at'])) {
            $validated['received_at'] = date('Y-m-d H:i:s', strtotime($validated['received_at']));
        }

        if (! empty($validated['expiry_date'])) {
            $validated['expiry_date'] = date('Y-m-d H:i:s', strtotime($validated['expiry_date']));
        }

        $fields = array_filter($validated, fn ($val) => $val !== null && $val !== '');
        $fields['id_warehouse'] = $idWarehouse;

        // Proses custom fields via CustomFieldManager
        $customDefs = $this->customFieldManager->getScopedDefinitions(Auth::user());
        $customFields = $this->customFieldManager->processRequestFields($request, $modelId, $customDefs);
        $fields = array_merge($fields, $customFields);

        $entryId = $this->entryStore->write($tenantId, $modelId, $fields);

        return redirect()->route('inventory.index', ['warehouse' => $warehouseId])
            ->with('success', "Barang '{$validated['name']}' berhasil disimpan ke StarDust Engine! (Entry ID: {$entryId})");
    }

    /**
     * Display a specific inventory item.
     */
    public function show(Request $request, int $id)
    {
        [$tenantId, $modelId, $warehouseId, $activeWarehouse, $warehouses] = $this->resolveContext($request);

        $entry = $this->entryStore->get($tenantId, $id);

        if (! $entry) {
            abort(404, 'Barang tidak ditemukan di StarDust engine.');
        }

        $item = (object) array_merge(['id' => $entry->id], $entry->fields);
        $customFieldDefs = $this->customFieldManager->getScopedDefinitions(Auth::user());

        return view('inventory.show', compact('item', 'activeWarehouse', 'warehouses', 'warehouseId', 'customFieldDefs'));
    }

    /**
     * Show edit form for an item.
     */
    public function edit(Request $request, int $id)
    {
        $user = Auth::user();
        if ($user && $user->isAdminPlatform()) {
            abort(403, 'Akses ditolak. Administrator Platform tidak mengelola inventaris barang.');
        }

        [$tenantId, $modelId, $warehouseId, $activeWarehouse, $warehouses] = $this->resolveContext($request);

        $entry = $this->entryStore->get($tenantId, $id);

        if (! $entry) {
            abort(404, 'Barang tidak ditemukan di StarDust engine.');
        }

        $item = (object) array_merge(['id' => $entry->id], $entry->fields);
        $customFieldDefs = $this->customFieldManager->getScopedDefinitions(Auth::user());

        return view('inventory.edit', compact('item', 'activeWarehouse', 'warehouses', 'warehouseId', 'customFieldDefs'));
    }

    /**
     * Update an item in StarDust engine.
     */
    public function update(Request $request, int $id)
    {
        $user = Auth::user();
        if ($user && $user->isAdminPlatform()) {
            abort(403, 'Akses ditolak. Administrator Platform tidak mengelola inventaris barang.');
        }

        [$tenantId, $modelId, $warehouseId] = $this->resolveContext($request);

        $validated = $request->validate([
            'warehouse' => 'required|integer',
            'name' => 'required|string|max:255',
            'sku' => 'required|string|max:100',
            'category' => 'required|string|max:100',
            'quantity' => 'required|integer|min:0',
            'price' => 'required|integer|min:0',
            'unit' => 'required|string|max:50',
            'supplier' => 'required|string|max:255',
            'location' => 'required|string|max:100',
            'min_stock' => 'required|integer|min:0',
            'weight_kg' => 'nullable|numeric|min:0',
            'volume_cbm' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',

            // Dynamic schemaless custom attributes
            'batch_number' => 'nullable|string|max:100',
            'received_at' => 'nullable|date',
            'expiry_date' => 'nullable|date',
            'warranty_months' => 'nullable|integer|min:0',
            'serial_number' => 'nullable|string|max:100',
        ]);

        $idWarehouse = (int) $validated['warehouse'];
        unset($validated['warehouse']);

        $validated['quantity'] = (int) $validated['quantity'];
        $validated['price'] = (int) $validated['price'];
        $validated['min_stock'] = (int) $validated['min_stock'];

        if (isset($validated['weight_kg']) && $validated['weight_kg'] !== '') {
            $validated['weight_kg'] = (float) $validated['weight_kg'];
        }

        if (isset($validated['volume_cbm']) && $validated['volume_cbm'] !== '') {
            $validated['volume_cbm'] = (float) $validated['volume_cbm'];
        }

        if (isset($validated['warranty_months']) && $validated['warranty_months'] !== '') {
            $validated['warranty_months'] = (int) $validated['warranty_months'];
        }

        if (! empty($validated['received_at'])) {
            $validated['received_at'] = date('Y-m-d H:i:s', strtotime($validated['received_at']));
        }

        if (! empty($validated['expiry_date'])) {
            $validated['expiry_date'] = date('Y-m-d H:i:s', strtotime($validated['expiry_date']));
        }

        $fields = array_filter($validated, fn ($val) => $val !== null && $val !== '');
        $fields['id_warehouse'] = $idWarehouse;

        // Proses custom fields via CustomFieldManager
        $customDefs = $this->customFieldManager->getScopedDefinitions(Auth::user());
        $customFields = $this->customFieldManager->processRequestFields($request, $modelId, $customDefs);
        $fields = array_merge($fields, $customFields);

        $this->entryStore->updateEntry($tenantId, $id, $fields);

        return redirect()->route('inventory.show', ['inventory' => $id, 'warehouse' => $warehouseId])
            ->with('success', "Barang '{$validated['name']}' berhasil diperbarui di StarDust Engine!");
    }

    /**
     * Perform quick Stock In (+ qty) movement.
     */
    public function stockIn(Request $request, int $id)
    {
        $user = Auth::user();
        if ($user && $user->isAdminPlatform()) {
            abort(403, 'Akses ditolak. Administrator Platform tidak mengelola inventaris barang.');
        }

        [$tenantId, , $warehouseId] = $this->resolveContext($request);

        $amount = (int) $request->input('amount', 1);
        $result = $this->stockMovementService->stockIn($tenantId, $id, $amount);

        if (! $result['success']) {
            return redirect()->back()->with('error', $result['message']);
        }

        return redirect()->back()->with('success', $result['message']);
    }

    /**
     * Perform quick Stock Out (- qty) movement.
     */
    public function stockOut(Request $request, int $id)
    {
        $user = Auth::user();
        if ($user && $user->isAdminPlatform()) {
            abort(403, 'Akses ditolak. Administrator Platform tidak mengelola inventaris barang.');
        }

        [$tenantId, , $warehouseId] = $this->resolveContext($request);

        $amount = (int) $request->input('amount', 1);
        $result = $this->stockMovementService->stockOut($tenantId, $id, $amount);

        if (! $result['success']) {
            return redirect()->back()->with('error', $result['message']);
        }

        return redirect()->back()->with('success', $result['message']);
    }

    /**
     * StarDust Bulk Ingestion — dikustomisasi lewat form: jumlah barang,
     * ukuran chunk, delay antar-chunk, dan mode (sync/async).
     */
    public function bulkImport(Request $request)
    {
        [$tenantId, $modelId, $warehouseId] = $this->resolveContext($request);

        $validated = $request->validate([
            'count' => 'required|integer|min:1|max:5000',
            'chunk_size' => 'nullable|integer|min:1|max:1000',
            'delay_ms' => 'nullable|integer|min:0|max:5000',
            'mode' => 'required|in:sync,async',
        ]);

        $count = (int) $validated['count'];
        $chunkSize = (int) ($validated['chunk_size'] ?? 500);
        $delayMs = (int) ($validated['delay_ms'] ?? 0);
        $mode = $validated['mode'];

        // Ambil kode gudang aktif via WarehouseRepository
        $activeWh = $this->warehouseRepository->findInTenant($tenantId, $warehouseId);
        $warehouseCode = $activeWh->code ?? 'GEN';

        $payloads = $this->fakeInventoryGenerator->generate($tenantId, $modelId, $warehouseId, $warehouseCode, $count);

        // --- Mode ASYNC
        if ($mode === 'async') {
            try {
                $jobId = $this->stardust->submitBulkWrite($tenantId, $payloads);

                return redirect()->route('inventory.index', ['warehouse' => $warehouseId])
                    ->with('success', "Bulk write ASYNC disubmit! Job #{$jobId->jobId} ({$count} barang). Job ini BARU diproses kalau proses Reconciler dijalankan terpisah: `vendor\\bin\\stardust reconciler`. Cek status: ".route('inventory.bulk-import.status', $jobId->jobId));
            } catch (\Throwable $e) {
                return redirect()->back()->with('error', 'Gagal submit async bulk write: '.$e->getMessage());
            }
        }

        // --- Mode SYNC
        try {
            app(\App\Support\TenantProvisioner::class)->ensureModelSlots($tenantId, $modelId);

            $options = new BulkIngestOptions(chunkSize: $chunkSize, interChunkDelayMicros: $delayMs * 1000);
            $result = $this->stardust->bulkWrite($payloads, $options);

            return redirect()->route('inventory.index', ['warehouse' => $warehouseId])
                ->with('success', "Bulk write SYNC berhasil! {$result->entriesCommitted} barang tersimpan dalam ".count($result->chunks)." chunk (ukuran chunk: {$chunkSize}, delay: {$delayMs}ms).");
        } catch (PayloadTooLargeException $e) {
            return redirect()->back()->with('error', "Jumlah {$count} terlalu besar untuk mode Sync (maksimal 1000). Gunakan mode Async untuk jumlah lebih besar.");
        }
    }

    /**
     * Cek status job bulk write async (dibaca dari stardust_import_jobs).
     */
    public function bulkImportStatus(Request $request, int $jobId)
    {
        [$tenantId, , $warehouseId] = $this->resolveContext($request);

        $job = $this->stardust->getImportJob($tenantId, $jobId);

        if (! $job) {
            return redirect()->route('inventory.index', ['warehouse' => $warehouseId])
                ->with('error', "Job import #{$jobId} tidak ditemukan.");
        }

        $message = "Job #{$job->id} — status: {$job->status} — {$job->entriesWritten}/{$job->entryCount} entri tertulis"
            .($job->chunks !== null ? " ({$job->chunks} chunk selesai)" : '')
            .($job->status === 'pending' ? '. Jalankan `vendor\\bin\\stardust reconciler` untuk memproses.' : '.');

        return redirect()->route('inventory.index', ['warehouse' => $warehouseId])
            ->with($job->status === 'failed' ? 'error' : 'success', $message);
    }

    /**
     * Delete an item from StarDust engine and physically remove from database table.
     */
    public function destroy(Request $request, int $id)
    {
        [$tenantId, $modelId, $warehouseId] = $this->resolveContext($request);

        $deleted = $this->stardust->deleteEntry($tenantId, $id);

        if (! $deleted) {
            return redirect()->route('inventory.index', ['warehouse' => $warehouseId])
                ->with('error', 'Gagal menghapus barang atau barang tidak ditemukan.');
        }

        // Hard-delete physical row from entry_data to ensure database row count decreases
        DB::table('entry_data')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->delete();

        return redirect()->route('inventory.index', ['warehouse' => $warehouseId])
            ->with('success', 'Barang berhasil dihapus dari StarDust Engine!');
    }
}
