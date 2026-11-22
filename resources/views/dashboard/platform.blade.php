@extends('layouts.app')

@section('title', 'Dashboard Platform Administrator • StarDust')

@section('content')
<div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 class="page-title">Dashboard Platform Administrator</h1>
        <p class="page-subtitle">Kelola seluruh tenant perusahaan, daftarkan perusahaan baru, dan tentukan Admin Perusahaan yang berwenang.</p>
    </div>
    <div style="display: flex; gap: 0.75rem; align-items: center;">
        <span class="role-badge role-badge-admin" style="padding: 0.4rem 0.8rem; font-size: 0.825rem;">
            Super-Admin Platform
        </span>
    </div>
</div>

<!-- Stats Grid -->
<div class="stats-grid" style="margin-bottom: 2rem;">
    <div class="stat-card">
        <div class="stat-label">Total Perusahaan (Tenant)</div>
        <div class="stat-value" style="color: #8b5cf6;">{{ $stats['total_companies'] }}</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Admin Perusahaan Terdaftar</div>
        <div class="stat-value" style="color: #a855f7;">{{ $stats['total_company_admins'] }}</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Gudang (Semua Tenant)</div>
        <div class="stat-value" style="color: #06b6d4;">{{ $stats['total_warehouses'] }}</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Pengguna Sistem</div>
        <div class="stat-value" style="color: #10b981;">{{ $stats['total_users'] }}</div>
    </div>
</div>

<!-- Quick Action Grid: Form Tambah Perusahaan & Form Daftarkan Admin Perusahaan -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
    
    <!-- 1. Form Daftarkan Perusahaan Baru -->
    <div class="panel" style="display: flex; flex-direction: column; justify-content: space-between;">
        <div>
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-color);">
                <div style="font-weight: 600; font-size: 1rem; color: var(--text-main); display: flex; align-items: center; gap: 0.5rem;">
                    <span style="display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; background: rgba(139, 92, 246, 0.15); color: #8b5cf6; border-radius: 6px; font-size: 0.85rem; font-weight: 700;">1</span>
                    Daftarkan Perusahaan Baru
                </div>
                <span style="font-size: 0.75rem; color: var(--text-muted); background: var(--bg-surface); padding: 2px 8px; border-radius: 4px;">Tenant Provisioning</span>
            </div>
            <p style="font-size: 0.825rem; color: var(--text-muted); margin-bottom: 1.25rem;">
                Mendaftarkan entitas perusahaan baru ke dalam database dan secara otomatis menyiapkan schema model StarDust Engine.
            </p>

            <form action="{{ route('companies.store') }}" method="POST" id="form-platform-create-company">
                @csrf
                <div style="display: flex; flex-direction: column; gap: 1rem; margin-bottom: 1.25rem;">
                    <div>
                        <label for="company_name" class="form-label" style="display: block; font-size: 0.825rem; margin-bottom: 0.35rem; font-weight: 500;">
                            Nama Perusahaan <span style="color: #ef4444;">*</span>
                        </label>
                        <input type="text" name="name" id="company_name" class="form-control" placeholder="Contoh: PT Sinar Logistik Nusantara" value="{{ old('name') }}" required style="width: 100%;">
                        @error('name') <span style="color: #ef4444; font-size: 0.75rem;">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label for="company_code" class="form-label" style="display: block; font-size: 0.825rem; margin-bottom: 0.35rem; font-weight: 500;">
                            Kode Perusahaan (Unik) <span style="color: #ef4444;">*</span>
                        </label>
                        <input type="text" name="code" id="company_code" class="form-control" placeholder="Contoh: SLN" value="{{ old('code') }}" required style="width: 100%; text-transform: uppercase;">
                        @error('code') <span style="color: #ef4444; font-size: 0.75rem;">{{ $message }}</span> @enderror
                        <small style="font-size: 0.75rem; color: var(--text-dim); display: block; margin-top: 0.25rem;">Kode akan otomatis dijadikan huruf kapital untuk penomoran SKU.</small>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary" id="btn-submit-company" style="width: 100%; justify-content: center;">
                    + Daftarkan & Siapkan Perusahaan
                </button>
            </form>
        </div>
    </div>

    <!-- 2. Form Daftarkan Admin Perusahaan -->
    <div class="panel" style="display: flex; flex-direction: column; justify-content: space-between;">
        <div>
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-color);">
                <div style="font-weight: 600; font-size: 1rem; color: var(--text-main); display: flex; align-items: center; gap: 0.5rem;">
                    <span style="display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; background: rgba(168, 85, 247, 0.15); color: #a855f7; border-radius: 6px; font-size: 0.85rem; font-weight: 700;">2</span>
                    Daftarkan Admin Perusahaan
                </div>
                <span style="font-size: 0.75rem; color: var(--text-muted); background: var(--bg-surface); padding: 2px 8px; border-radius: 4px;">User & Access Level</span>
            </div>
            <p style="font-size: 0.825rem; color: var(--text-muted); margin-bottom: 1.25rem;">
                Membuat akun pimpinan perusahaan dan menugaskannya langsung ke tenant terkait melalui relasi <code>company_admins</code>.
            </p>

            <form action="{{ route('register.post') }}" method="POST" id="form-platform-register-admin">
                @csrf
                <input type="hidden" name="role" value="admin_perusahaan">
                
                <div style="display: flex; flex-direction: column; gap: 1rem; margin-bottom: 1.25rem;">
                    <div>
                        <label for="admin_name" class="form-label" style="display: block; font-size: 0.825rem; margin-bottom: 0.35rem; font-weight: 500;">
                            Nama Lengkap Admin <span style="color: #ef4444;">*</span>
                        </label>
                        <input type="text" name="name" id="admin_name" class="form-control" placeholder="Contoh: Hendra Gunawan" required style="width: 100%;">
                    </div>
                    <div>
                        <label for="admin_email" class="form-label" style="display: block; font-size: 0.825rem; margin-bottom: 0.35rem; font-weight: 500;">
                            Email Admin Perusahaan <span style="color: #ef4444;">*</span>
                        </label>
                        <input type="email" name="email" id="admin_email" class="form-control" placeholder="admin@perusahaan.com" required style="width: 100%;">
                    </div>
                    <div>
                        <label for="target_company_id" class="form-label" style="display: block; font-size: 0.825rem; margin-bottom: 0.35rem; font-weight: 500;">
                            Perusahaan yang Dikelola <span style="color: #ef4444;">*</span>
                        </label>
                        <select name="company_id" id="target_company_id" class="form-control" required style="width: 100%; cursor: pointer;">
                            <option value="">-- Pilih Perusahaan Terdaftar --</option>
                            @foreach ($companies as $c)
                                <option value="{{ $c->id }}">
                                    {{ $c->name }} ({{ $c->code }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary" id="btn-submit-company-admin" style="width: 100%; justify-content: center; background: #7c3aed; border-color: #6d28d9;">
                    + Daftarkan Admin Perusahaan
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Daftar Perusahaan & Admin Pengelolanya -->
<div class="panel" style="margin-bottom: 2rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem; padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-color); flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h2 style="font-size: 1.1rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.25rem;">Daftar Perusahaan & Status Admin</h2>
            <p style="font-size: 0.825rem; color: var(--text-muted); margin: 0;">Seluruh tenant yang terdaftar beserta rincian admin dan jumlah gudangnya.</p>
        </div>
        <a href="{{ route('companies.index') }}" class="btn btn-secondary btn-sm" id="btn-view-companies">
            Halaman Perusahaan Lengkap →
        </a>
    </div>

    <div class="table-container" style="overflow-x: auto;">
        <table class="custom-table" style="width: 100%;">
            <thead>
                <tr>
                    <th style="width: 70px;">ID Tenant</th>
                    <th>Nama Perusahaan</th>
                    <th style="width: 100px;">Kode</th>
                    <th>Admin Perusahaan Pengelola</th>
                    <th style="width: 110px; text-align: center;">Jml Gudang</th>
                    <th style="width: 100px; text-align: center;">Jml Staff</th>
                    <th style="text-align: right; width: 180px;">Aksi Cepat</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($companies as $company)
                    <tr>
                        <td style="font-weight: 600; color: var(--text-dim);">#{{ $company->id }}</td>
                        <td>
                            <div style="font-weight: 600; color: var(--text-main);">{{ $company->name }}</div>
                            @if ($company->id === $activeCompanyId)
                                <span style="display: inline-block; font-size: 0.7rem; color: #10b981; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.3); padding: 1px 6px; border-radius: 4px; margin-top: 3px;">
                                    ● Sedang Aktif di Sesi
                                </span>
                            @endif
                        </td>
                        <td>
                            <span class="sku-code" style="padding: 2px 8px;">{{ $company->code }}</span>
                        </td>
                        <td>
                            @if ($company->companyAdmins->isNotEmpty())
                                <div style="display: flex; flex-direction: column; gap: 4px;">
                                    @foreach ($company->companyAdmins as $admin)
                                        <div style="font-size: 0.85rem; display: flex; align-items: center; gap: 0.4rem;">
                                            <span style="font-weight: 500; color: #a855f7;">{{ $admin->name }}</span>
                                            <span style="font-size: 0.75rem; color: var(--text-dim);">({{ $admin->email }})</span>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <span style="font-size: 0.8rem; color: #f59e0b; background: rgba(245, 158, 11, 0.1); padding: 2px 8px; border-radius: 4px; border: 1px solid rgba(245, 158, 11, 0.25);">
                                    Belum ada Admin Perusahaan
                                </span>
                            @endif
                        </td>
                        <td style="text-align: center; font-weight: 600; color: #06b6d4;">
                            {{ $company->warehouse_count ?? 0 }}
                        </td>
                        <td style="text-align: center; font-weight: 600; color: var(--text-muted);">
                            {{ $company->users_count }}
                        </td>
                        <td style="text-align: right;">
                            <div style="display: inline-flex; gap: 0.4rem; align-items: center;">
                                @if ($company->id !== $activeCompanyId)
                                    <form action="{{ route('companies.select', $company) }}" method="POST" style="display: inline;">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm" title="Masuk ke konteks perusahaan ini">
                                            Pilih
                                        </button>
                                    </form>
                                @endif
                                <a href="javascript:void(0)" onclick="selectCompanyForAdminRegister('{{ $company->id }}')" class="btn btn-primary btn-sm" style="font-size: 0.75rem; padding: 0.25rem 0.5rem;" title="Tambah Admin untuk perusahaan ini">
                                    + Admin
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 2rem; color: var(--text-muted);">
                            Belum ada perusahaan yang terdaftar. Silakan daftarkan perusahaan pertama di atas.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
    function selectCompanyForAdminRegister(companyId) {
        const select = document.getElementById('target_company_id');
        if (select) {
            select.value = companyId;
            select.scrollIntoView({ behavior: 'smooth', block: 'center' });
            document.getElementById('admin_name').focus();
        }
    }
</script>
@endsection
