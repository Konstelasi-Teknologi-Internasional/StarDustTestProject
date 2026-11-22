<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Repositories\WarehouseRepository;
use App\Support\Tenant;

class PlatformDashboardController extends Controller
{
    public function __construct(
        private readonly WarehouseRepository $warehouseRepository
    ) {}

    public function index()
    {
        $companies = Company::with(['companyAdmins', 'users'])
            ->withCount('users')
            ->orderBy('name')
            ->get();

        $companyAdmins = User::where('role', UserRole::AdminPerusahaan)
            ->with('managedCompanies')
            ->orderBy('name')
            ->get();

        // Hitung total gudang di seluruh perusahaan
        $totalWarehouses = 0;
        foreach ($companies as $company) {
            $whCount = $this->warehouseRepository->listForTenant($company->id)->count();
            $company->warehouse_count = $whCount;
            $totalWarehouses += $whCount;
        }

        $stats = [
            'total_companies' => $companies->count(),
            'total_company_admins' => $companyAdmins->count(),
            'total_warehouses' => $totalWarehouses,
            'total_users' => User::count(),
        ];

        $activeCompanyId = Tenant::id();

        return view('dashboard.platform', compact('companies', 'companyAdmins', 'stats', 'activeCompanyId'));
    }
}
