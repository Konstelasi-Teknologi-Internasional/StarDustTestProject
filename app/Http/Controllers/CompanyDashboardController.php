<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Repositories\InventoryStatsRepository;
use App\Repositories\WarehouseRepository;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use StarDust\Read\EntryQuery;
use StarDust\StarDust;

class CompanyDashboardController extends Controller
{
    public function __construct(
        private readonly WarehouseRepository $warehouseRepository,
        private readonly InventoryStatsRepository $statsRepository,
        private readonly StarDust $stardust
    ) {}

    public function index(Request $request)
    {
        $authUser = Auth::user();
        $managedCompanies = $authUser->managedCompanies()->orderBy('name')->get();

        // Resolusi perusahaan aktif
        $activeCompanyId = session(Tenant::SESSION_KEY);
        if (! $activeCompanyId && $managedCompanies->isNotEmpty()) {
            $activeCompanyId = $managedCompanies->first()->id;
            session([Tenant::SESSION_KEY => $activeCompanyId]);
        }

        $activeCompany = $activeCompanyId ? Company::find($activeCompanyId) : null;

        if (! $activeCompany && $managedCompanies->isNotEmpty()) {
            $activeCompany = $managedCompanies->first();
            $activeCompanyId = $activeCompany->id;
            session([Tenant::SESSION_KEY => $activeCompanyId]);
        }

        if (! $activeCompany) {
            return view('dashboard.company', [
                'activeCompany' => null,
                'managedCompanies' => collect(),
                'warehouses' => collect(),
                'warehouseStaff' => collect(),
                'recentItems' => collect(),
                'stats' => [
                    'total_warehouses' => 0,
                    'total_admin_gudang' => 0,
                    'total_staff_gudang' => 0,
                    'total_items' => 0,
                    'total_stock' => 0,
                    'total_value' => 0,
                    'low_stock_count' => 0,
                ],
            ]);
        }

        // 1. Gudang milik perusahaan ini
        $warehouses = $this->warehouseRepository->listForTenant($activeCompany->id);

        // 2. Admin Gudang & Staff di perusahaan ini
        $warehouseStaff = User::where('company_id', $activeCompany->id)
            ->whereIn('role', [UserRole::AdminGudang, UserRole::StaffGudang])
            ->orderBy('name')
            ->get();

        // Map penugasan gudang ke staff
        $staffIds = $warehouseStaff->pluck('id')->toArray();
        $staffWarehouses = DB::table('warehouse_staff')
            ->whereIn('user_id', $staffIds)
            ->get()
            ->groupBy('user_id');

        foreach ($warehouseStaff as $st) {
            $whAssigned = $staffWarehouses->get($st->id, collect())->pluck('warehouse_id')->toArray();
            if (empty($whAssigned) && $st->id_warehouse) {
                $whAssigned = [(int) $st->id_warehouse];
            }
            $st->assigned_wh_names = $warehouses->whereIn('id', $whAssigned)->pluck('name')->implode(', ') ?: 'Belum Ada';
        }

        // 3. Statistik Inventaris Barang & Ringkasan Barang
        $models = $this->stardust->listModels($activeCompany->id);
        $barangModel = collect($models)->firstWhere('name', config('stardust.item_model_name', 'barang'));

        $inventoryStats = [
            'total_items' => 0,
            'total_stock' => 0,
            'total_value' => 0,
            'low_stock_count' => 0,
        ];
        $recentItems = collect();

        if ($barangModel) {
            $statsData = $this->statsRepository->getWarehouseStats($activeCompany->id, $barangModel->modelId, null);
            $inventoryStats = $statsData['stats'];

            try {
                $page = $this->stardust->read(new EntryQuery(
                    tenantId: $activeCompany->id,
                    modelId: $barangModel->modelId,
                    pageSize: 8,
                ));
                $recentItems = collect($page->rows)->map(function ($row) {
                    return (object) array_merge(['id' => $row->id], $row->fields);
                });
            } catch (\Throwable $e) {
                // Abaikan jika belum ada data barang
            }
        }

        $stats = [
            'total_warehouses' => $warehouses->count(),
            'total_admin_gudang' => $warehouseStaff->filter->isAdminGudang()->count(),
            'total_staff_gudang' => $warehouseStaff->filter->isStaffGudang()->count(),
            'total_items' => $inventoryStats['total_items'],
            'total_stock' => $inventoryStats['total_stock'],
            'total_value' => $inventoryStats['total_value'],
            'low_stock_count' => $inventoryStats['low_stock_count'],
        ];

        return view('dashboard.company', compact(
            'activeCompany',
            'managedCompanies',
            'warehouses',
            'warehouseStaff',
            'recentItems',
            'stats'
        ));
    }
}
