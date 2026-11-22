@extends('layouts.app')

@section('title', 'Dashboard Admin Perusahaan • StarDust')

@section('content')
<div class="page-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 class="page-title">
            Dashboard Admin Perusahaan
            @if ($activeCompany)
                <span style="font-weight: 400; color: #a855f7;">— {{ $activeCompany->name }}</span>
            @endif
        </h1>
        <p class="page-subtitle">Kelola operasional perusahaan Anda: Tambah Gudang, Tambah Admin Gudang, dan Tambah Barang ke StarDust Engine.</p>
    </div>
    
    <div style="display: flex; gap: 0.75rem; align-items: center; flex-wrap: wrap;">
        @if ($managedCompanies->count() > 1)
            <div style="display: flex; align-items: center; gap: 0.5rem; background: var(--bg-card); padding: 4px 10px; border-radius: 6px; border: 1px solid var(--border-color);">
                <span style="font-size: 0.8rem; color: var(--text-muted);">Pindah Perusahaan:</span>
                <form action="" method="POST" id="form-switch-company" style="display: inline;">
                    @csrf
                    <select class="form-control" onchange="window.location.href=this.value" style="padding: 2px 8px; font-size: 0.8rem; width: auto;">
                        @foreach ($managedCompanies as $mc)
                            <option value="{{ route('companies.select', $mc) }}" {{ $activeCompany && $activeCompany->id === $mc->id ? 'selected' : '' }}>
                                {{ $mc->name }} ({{ $mc->code }})
                            </option>
                        @endforeach
                    </select>
                </form>
            </div>
        @endif
        <span class="role-badge" style="background:#7c3aed;color:#fff;padding:0.35rem 0.75rem;border-radius:4px;font-size:0.8rem;font-weight:600;">
            Admin Perusahaan
        </span>
    </div>
</div>

<!-- Stats Grid -->
<div class="stats-grid" style="margin-bottom: 2rem;">
    <div class="stat-card">
        <div class="stat-label">Total Gudang Perusahaan</div>
        <div class="stat-value" style="color: #06b6d4;">{{ $stats['total_warehouses'] }}</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Admin Gudang Terdaftar</div>
        <div class="stat-value" style="color: #3b82f6;">{{ $stats['total_admin_gudang'] }}</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Jenis Barang (SKU)</div>
        <div class="stat-value" style="color: #8b5cf6;">{{ $stats['total_items'] }}</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Stok Fisik Barang</div>
        <div class="stat-value" style="color: #10b981;">{{ number_format($stats['total_stock'], 0, ',', '.') }} <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-dim);">unit</span></div>
    </div>
</div>

<!-- 3 KARTU TUGAS UTAMA ADMIN PERUSAHAAN -->
<div style="margin-bottom: 2.5rem;">
    <div style="font-size: 1.1rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem;">
        <span>🎯 Tugas & Aksi Utama Admin Perusahaan</span>
    </div>
    <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 1.25rem;">
        Sebagai Admin Perusahaan, wewenang penuh Anda adalah menambah gudang baru, menugaskan admin gudang, dan meregistrasikan barang ke StarDust Engine.
    </p>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem;">
        
        <!-- Tugas 1: Tambah Gudang -->
        <div class="panel" style="border-top: 3px solid #06b6d4; display: flex; flex-direction: column; justify-content: space-between; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='translateY(0)'">
            <div>
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.75rem;">
                    <span style="font-size: 1.5rem;">🏢</span>
                    <span style="font-size: 0.75rem; font-weight: 600; color: #06b6d4; background: rgba(6, 182, 212, 0.1); padding: 2px 8px; border-radius: 4px;">Tugas 1</span>
                </div>
                <h3 style="font-size: 1.1rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.5rem;">Tambah Gudang Baru</h3>
                <p style="font-size: 0.825rem; color: var(--text-muted); line-height: 1.5; margin-bottom: 1.25rem;">
                    Buka titik lokasi pergudangan atau pusat distribusi baru untuk perusahaan <strong>{{ $activeCompany->name ?? 'ini' }}</strong> di StarDust Engine.
                </p>
            </div>
            <a href="{{ route('warehouses.create') }}" class="btn btn-primary" id="btn-dashboard-add-warehouse" style="width: 100%; justify-content: center; background: #0891b2; border-color: #0e7490;">
                + Tambah Gudang Baru
            </a>
        </div>

        <!-- Tugas 2: Tambah Admin Gudang -->
        <div class="panel" style="border-top: 3px solid #3b82f6; display: flex; flex-direction: column; justify-content: space-between; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='translateY(0)'">
            <div>
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.75rem;">
                    <span style="font-size: 1.5rem;">👤</span>
                    <span style="font-size: 0.75rem; font-weight: 600; color: #3b82f6; background: rgba(59, 130, 246, 0.1); padding: 2px 8px; border-radius: 4px;">Tugas 2</span>
                </div>
                <h3 style="font-size: 1.1rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.5rem;">Tambah Admin Gudang</h3>
                <p style="font-size: 0.825rem; color: var(--text-muted); line-height: 1.5; margin-bottom: 1.25rem;">
                    Daftarkan personil penanggung jawab gudang baru yang bertugas mengelola stok barang dan penugasan staf harian.
                </p>
            </div>
            <a href="{{ route('register') }}?role=admin_gudang{{ $activeCompany ? '&company_id='.$activeCompany->id : '' }}" class="btn btn-primary" id="btn-dashboard-add-admin-gudang" style="width: 100%; justify-content: center; background: #2563eb; border-color: #1d4ed8;">
                + Tambah Admin Gudang
            </a>
        </div>

        <!-- Tugas 3: Tambah Barang -->
        <div class="panel" style="border-top: 3px solid #8b5cf6; display: flex; flex-direction: column; justify-content: space-between; transition: transform 0.2s;" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='translateY(0)'">
            <div>
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.75rem;">
                    <span style="font-size: 1.5rem;">📦</span>
                    <span style="font-size: 0.75rem; font-weight: 600; color: #8b5cf6; background: rgba(139, 92, 246, 0.1); padding: 2px 8px; border-radius: 4px;">Tugas 3</span>
                </div>
                <h3 style="font-size: 1.1rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.5rem;">Tambah Barang Baru</h3>
                <p style="font-size: 0.825rem; color: var(--text-muted); line-height: 1.5; margin-bottom: 1.25rem;">
                    Registrasikan entri barang baru lengkap dengan SKU, kategori, harga, dan atribut dinamis StarDust Engine ke gudang pilihan.
                </p>
            </div>
            <a href="{{ route('inventory.create') }}" class="btn btn-primary" id="btn-dashboard-add-item" style="width: 100%; justify-content: center; background: #7c3aed; border-color: #6d28d9;">
                + Registrasi Barang Baru
            </a>
        </div>
    </div>
</div>

<!-- Grid Daftar Gudang & Daftar Admin Gudang -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(450px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
    
    <!-- Daftar Gudang Perusahaan -->
    <div class="panel">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-color);">
            <div style="font-weight: 600; font-size: 1rem; color: var(--text-main);">
                🏢 Gudang Perusahaan ({{ $warehouses->count() }})
            </div>
            <a href="{{ route('warehouses.create') }}" class="btn btn-secondary btn-sm" id="btn-link-create-warehouse">
                + Gudang
            </a>
        </div>

        <div class="table-container" style="overflow-x: auto;">
            <table class="custom-table" style="width: 100%;">
                <thead>
                    <tr>
                        <th>Nama Gudang</th>
                        <th>Kode</th>
                        <th>Manajer</th>
                        <th style="text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($warehouses as $wh)
                        <tr>
                            <td>
                                <div style="font-weight: 600; color: var(--text-main);">{{ $wh->name }}</div>
                                <div style="font-size: 0.75rem; color: var(--text-dim);">{{ $wh->location ?? '-' }}</div>
                            </td>
                            <td>
                                <span class="sku-code" style="padding: 2px 6px;">{{ $wh->code ?? '-' }}</span>
                            </td>
                            <td style="font-size: 0.85rem; color: var(--text-muted);">
                                {{ $wh->manager ?? '-' }}
                            </td>
                            <td style="text-align: right;">
                                <a href="{{ route('inventory.index', ['warehouse' => $wh->id]) }}" class="btn btn-secondary btn-sm" style="font-size: 0.75rem; padding: 2px 8px;">
                                    Buka Ledger →
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">
                                Belum ada gudang terdaftar. Klik "+ Tambah Gudang Baru" di atas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Daftar Admin Gudang & Staff -->
    <div class="panel">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-color);">
            <div style="font-weight: 600; font-size: 1rem; color: var(--text-main);">
                👥 Personil Gudang ({{ $warehouseStaff->count() }})
            </div>
            <div style="display: flex; gap: 0.4rem;">
                <a href="{{ route('staff.index') }}" class="btn btn-secondary btn-sm">
                    Atur Staff
                </a>
                <a href="{{ route('register') }}?role=admin_gudang{{ $activeCompany ? '&company_id='.$activeCompany->id : '' }}" class="btn btn-primary btn-sm">
                    + Admin Gudang
                </a>
            </div>
        </div>

        <div class="table-container" style="overflow-x: auto;">
            <table class="custom-table" style="width: 100%;">
                <thead>
                    <tr>
                        <th>Nama Personil</th>
                        <th>Peran (Role)</th>
                        <th>Gudang Penugasan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($warehouseStaff as $st)
                        <tr>
                            <td>
                                <div style="font-weight: 600; color: var(--text-main);">{{ $st->name }}</div>
                                <div style="font-size: 0.75rem; color: var(--text-dim);">{{ $st->email }}</div>
                            </td>
                            <td>
                                @if ($st->isAdminGudang())
                                    <span style="font-size: 0.75rem; font-weight: 600; color: #0284c7; background: rgba(2, 132, 199, 0.1); padding: 2px 6px; border-radius: 4px; border: 1px solid rgba(2, 132, 199, 0.3);">
                                        Admin Gudang
                                    </span>
                                @else
                                    <span style="font-size: 0.75rem; font-weight: 500; color: #64748b; background: rgba(100, 116, 139, 0.1); padding: 2px 6px; border-radius: 4px;">
                                        Staff Gudang
                                    </span>
                                @endif
                            </td>
                            <td style="font-size: 0.8rem; color: var(--text-muted);">
                                {{ $st->assigned_wh_names ?? '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" style="text-align: center; padding: 1.5rem; color: var(--text-muted);">
                                Belum ada personil terdaftar. Klik "+ Tambah Admin Gudang" di atas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Ringkasan Barang Terkini -->
<div class="panel">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-color); flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h2 style="font-size: 1rem; font-weight: 600; color: var(--text-main); margin-bottom: 0.2rem;">📦 Ringkasan Barang Terbaru</h2>
            <p style="font-size: 0.8rem; color: var(--text-muted); margin: 0;">Barang yang tersimpan dalam StarDust Engine untuk perusahaan ini.</p>
        </div>
        <div style="display: flex; gap: 0.5rem; align-items: center;">
            <a href="{{ route('inventory.create') }}" class="btn btn-primary btn-sm" id="btn-add-item-bottom">
                + Tambah Barang
            </a>
            <a href="{{ route('inventory.index') }}" class="btn btn-secondary btn-sm" id="btn-view-all-inventory">
                Buka Seluruh Ledger Barang →
            </a>
        </div>
    </div>

    <div class="table-container" style="overflow-x: auto;">
        <table class="custom-table" style="width: 100%;">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Nama Barang</th>
                    <th>Kategori</th>
                    <th style="text-align: center;">Stok</th>
                    <th>Harga Satuan</th>
                    <th>Lokasi Rak</th>
                    <th style="text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recentItems as $item)
                    <tr>
                        <td>
                            <span class="sku-code">{{ $item->sku ?? '-' }}</span>
                        </td>
                        <td>
                            <div style="font-weight: 600; color: var(--text-main);">{{ $item->name ?? '-' }}</div>
                            <div style="font-size: 0.75rem; color: var(--text-dim);">Supplier: {{ $item->supplier ?? '-' }}</div>
                        </td>
                        <td>
                            <span class="badge-category-text">{{ $item->category ?? '-' }}</span>
                        </td>
                        <td style="text-align: center;">
                            <span style="font-weight: 600; {{ ($item->quantity ?? 0) <= ($item->min_stock ?? 0) ? 'color: #ef4444;' : 'color: #10b981;' }}">
                                {{ $item->quantity ?? 0 }} {{ $item->unit ?? 'Unit' }}
                            </span>
                        </td>
                        <td>Rp {{ number_format((int) ($item->price ?? 0), 0, ',', '.') }}</td>
                        <td style="font-size: 0.825rem; color: var(--text-muted);">{{ $item->location ?? '-' }}</td>
                        <td style="text-align: right;">
                            <a href="{{ route('inventory.show', $item->id) }}" class="btn btn-secondary btn-sm" style="font-size: 0.75rem; padding: 2px 8px;">
                                Detail
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 2rem; color: var(--text-muted);">
                            Belum ada barang di inventaris perusahaan ini. Silakan klik "+ Tambah Barang Baru" di atas.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
