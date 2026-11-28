<?php

namespace App\Http\Controllers;

use App\Support\Tenant;
use App\Support\TenantEntryStore;
use App\Support\TenantProvisioner;
use Illuminate\Http\Request;
use StarDust\StarDust;

class WarehouseController extends Controller
{
    public function __construct(
        private readonly StarDust $stardust,
        private readonly TenantProvisioner $provisioner,
        private readonly TenantEntryStore $entryStore,
    ) {}

    public function create(Request $request)
    {
        $user = auth()->user();

        if (! $user || ! $user->isAdminPerusahaan()) {
            abort(403, 'Akses ditolak. Penambahan gudang hanya dapat dilakukan oleh Admin Perusahaan.');
        }

        $managedCompanies = $user->managedCompanies()->orderBy('name')->get();
        if ($managedCompanies->isEmpty() && $user->company) {
            $managedCompanies = collect([$user->company]);
        }

        // Support switching / setting company via ?company_id= query param
        $reqCompanyId = $request->query('company_id');
        if ($reqCompanyId && $managedCompanies->pluck('id')->contains((int) $reqCompanyId)) {
            session([Tenant::SESSION_KEY => (int) $reqCompanyId]);
        }

        $activeCompany = Tenant::company();
        if (! $activeCompany && $managedCompanies->isNotEmpty()) {
            $activeCompany = $managedCompanies->first();
            session([Tenant::SESSION_KEY => $activeCompany->id]);
        }

        if (! $activeCompany) {
            return redirect()->route('companies.index')
                ->with('error', 'Pilih perusahaan terlebih dahulu sebelum menambah gudang.');
        }

        return view('warehouses.create', compact('activeCompany', 'managedCompanies'));
    }

    public function store(Request $request)
    {
        $user = auth()->user();

        if (! $user || ! $user->isAdminPerusahaan()) {
            abort(403, 'Akses ditolak. Penambahan gudang hanya dapat dilakukan oleh Admin Perusahaan.');
        }

        $managedCompanies = $user->managedCompanies()->orderBy('name')->get();
        if ($managedCompanies->isEmpty() && $user->company) {
            $managedCompanies = collect([$user->company]);
        }

        // Jika form mengirim company_id terverifikasi, gunakan itu
        $targetCompanyId = $request->input('company_id', session(Tenant::SESSION_KEY));
        if ($targetCompanyId && $managedCompanies->pluck('id')->contains((int) $targetCompanyId)) {
            session([Tenant::SESSION_KEY => (int) $targetCompanyId]);
        }

        $activeCompany = Tenant::company();
        if (! $activeCompany && $managedCompanies->isNotEmpty()) {
            $activeCompany = $managedCompanies->first();
            session([Tenant::SESSION_KEY => $activeCompany->id]);
        }

        if (! $activeCompany) {
            return redirect()->route('companies.index')
                ->with('error', 'Pilih perusahaan terlebih dahulu sebelum menambah gudang.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50',
            'location' => 'required|string|max:255',
            'manager' => 'required|string|max:255',
            'company_id' => 'nullable|integer',
        ]);

        $tenantId = $activeCompany->id;
        $models = $this->stardust->listModels($tenantId);
        $gudangModel = collect($models)->firstWhere('name', config('stardust.warehouse_model_name', 'gudang'));

        if (! $gudangModel) {
            // Auto-provision schema StarDust untuk tenant ini jika belum terdaftar
            try {
                $this->provisioner->provision($tenantId);
                $models = $this->stardust->listModels($tenantId);
                $gudangModel = collect($models)->firstWhere('name', config('stardust.warehouse_model_name', 'gudang'));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (! $gudangModel) {
            return redirect()->back()->with('error', 'Gagal mendaftarkan model gudang di StarDust Engine untuk perusahaan ini.')->withInput();
        }

        $fields = [
            'name' => $validated['name'],
            'code' => strtoupper($validated['code']),
            'location' => $validated['location'],
            'manager' => $validated['manager'],
        ];

        $entryId = $this->entryStore->write($tenantId, $gudangModel->modelId, $fields);

        session(['active_warehouse' => $entryId]);

        return redirect()->route('company.dashboard')
            ->with('success', "Gudang '{$validated['name']}' ({$validated['code']}) berhasil ditambahkan ke StarDust untuk {$activeCompany->name}!");
    }
}
