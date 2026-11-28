@extends('layouts.app')

@section('title', 'Ledger Barang - ' . ($activeWarehouse->name ?? 'Belum Memiliki Gudang') . ' • StarDust Engine')
@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Ledger Inventory & Logistik</h1>
        <p class="page-subtitle">Sistem manajemen barang & stok gudang berbasis StarDust Engine</p>
    </div>
    <div style="display: flex; gap: 0.75rem;">
        @if (Auth::user()?->isAdminPerusahaan() || Auth::user()?->isAdminGudang())
            <details style="display: inline-block;">
                <summary class="btn btn-secondary" id="btn-bulk-import" style="cursor: pointer; list-style: none;">
                    Bulk Write
                </summary>
                <form action="{{ route('inventory.bulk-import') }}" method="POST" class="panel" style="position: absolute; z-index: 20; margin-top: 0.5rem; padding: 1rem; min-width: 260px;">
                    @csrf
                    <div style="margin-bottom: 0.75rem;">
                        <label style="display:block; font-size:0.75rem; color: var(--text-muted); margin-bottom:0.25rem;">Jumlah Barang</label>
                        <input type="number" name="count" class="form-control" value="100" min="1" max="5000" style="width:100%;" required>
                    </div>
                    <div style="margin-bottom: 0.75rem;">
                        <label style="display:block; font-size:0.75rem; color: var(--text-muted); margin-bottom:0.25rem;">Ukuran Chunk</label>
                        <input type="number" name="chunk_size" class="form-control" value="500" min="1" max="1000" style="width:100%;">
                    </div>
                    <div style="margin-bottom: 0.75rem;">
                        <label style="display:block; font-size:0.75rem; color: var(--text-muted); margin-bottom:0.25rem;">Delay Antar-Chunk (ms)</label>
                        <input type="number" name="delay_ms" class="form-control" value="0" min="0" max="5000" style="width:100%;">
                    </div>
                    <div style="margin-bottom: 0.75rem;">
                        <label style="display:block; font-size:0.75rem; color: var(--text-muted); margin-bottom:0.25rem;">Mode</label>
                        <select name="mode" class="form-control" style="width:100%;">
                            <option value="sync">Sync (langsung, maks 1000)</option>
                            <option value="async">Async (antrian, diproses Reconciler)</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;">Jalankan</button>
                </form>
            </details>
        @endif
        @if ($activeWarehouse && !Auth::user()?->isAdminPlatform())
            <a href="{{ route('inventory.create') }}" class="btn btn-primary" id="btn-add-item">
                + Tambah Barang
            </a>
        @endif
    </div>
</div>

@if (!$activeWarehouse)
    <div class="alert alert-warning" style="background-color: #fffbeb; border: 1px solid #fcd34d; color: #92400e; padding: 1.25rem; border-radius: 8px; margin-bottom: 1.5rem;" id="no-warehouse-warning">
        <div style="display: flex; align-items: flex-start; gap: 0.75rem;">
            <div style="font-size: 1.5rem; line-height: 1;">⚠️</div>
            <div>
                <h4 style="margin: 0 0 0.35rem 0; color: #b45309; font-weight: 600; font-size: 1.05rem;">Anda Belum Memiliki Gudang Penugasan</h4>
                <p style="margin: 0; font-size: 0.9rem; line-height: 1.5;">
                    Akun Anda terdaftar sebagai <strong>Staff Gudang</strong>, namun belum ditugaskan di gudang mana pun. 
                    Pilihan gudang saat registrasi adalah opsional. Silakan hubungi <strong>Administrator System</strong> untuk memberikan akses penugasan gudang Anda melalui menu <em>Atur Staff</em>.
                </p>
            </div>
        </div>
    </div>
@endif

<!-- Stats Grid -->
<div class="stats-grid">
    <div class="stat-card" id="stat-total-items">
        <div class="stat-label">Total Jenis Barang</div>
        <div class="stat-value">{{ number_format($stats['total_items']) }}</div>
    </div>
    <div class="stat-card" id="stat-total-stock">
        <div class="stat-label">Total Stok Fisik</div>
        <div class="stat-value">{{ number_format($stats['total_stock']) }}</div>
    </div>
    <div class="stat-card" id="stat-total-value">
        <div class="stat-label">Nilai Aset Gudang</div>
        <div class="stat-value">Rp {{ number_format($stats['total_value'], 0, ',', '.') }}</div>
    </div>
    <div class="stat-card" id="stat-low-stock">
        <div class="stat-label">Peringatan Stok Rendah</div>
        <div class="stat-value" style="{{ $stats['low_stock_count'] > 0 ? 'color: #ef4444;' : '' }}">
            {{ number_format($stats['low_stock_count']) }}
        </div>
    </div>
</div>

<!-- Main Table Panel -->
<div class="panel">
    <!-- Filter Bar -->
    <form action="{{ route('inventory.index') }}" method="GET" class="filter-bar" id="inventory-filter-form">
        <input type="hidden" name="warehouse" value="{{ $warehouseId }}">
        @if($currentSort)
            <input type="hidden" name="sort" value="{{ $currentSort }}">
        @endif
        @if($currentDir)
            <input type="hidden" name="dir" value="{{ $currentDir }}">
        @endif

        <div class="filter-group">
            <div class="search-input-wrapper">
                <button type="submit" class="search-icon-btn" id="btn-search-submit" title="Cari">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                </button>
                <input type="text" 
                       name="search" 
                       class="form-control" 
                       placeholder="Cari nama barang..." 
                       value="{{ $currentSearch }}"
                       id="search-input"
                       style="width: 260px;">
            </div>

            @php
                $selectedCatList = (array) ($currentCategory ?? []);
                $selectedCount = count($selectedCatList);
                $dropdownLabel = 'Semua Kategori';
                if ($selectedCount === 1) {
                    $dropdownLabel = $selectedCatList[0];
                } elseif ($selectedCount > 1) {
                    $dropdownLabel = $selectedCount . ' Kategori Dipilih';
                }
            @endphp

            <details class="multi-select-dropdown" style="position: relative; display: inline-block;">
                <summary class="form-control" style="cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; min-width: 180px; user-select: none; list-style: none;">
                    <span>{{ $dropdownLabel }}</span>
                    <small style="color: var(--text-muted); font-size: 0.7rem;">▼</small>
                </summary>
                <div style="position: absolute; top: 100%; left: 0; z-index: 100; margin-top: 4px; background: var(--bg-card); border: 1px solid var(--border-color); color: var(--text-main); box-shadow: var(--shadow-lg); padding: 0.75rem; min-width: 220px; max-height: 280px; overflow-y: auto;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; padding-bottom: 0.5rem; border-bottom: 1px solid var(--border-color);">
                        <span style="font-size: 0.75rem; font-weight: 600; color: var(--text-muted);">Pilih Kategori</span>
                        <button type="submit" class="btn btn-primary btn-sm" style="padding: 2px 10px; font-size: 0.75rem;">Terapkan</button>
                    </div>
                    @foreach ($categories as $cat)
                        <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem; padding: 0.35rem 0.25rem; cursor: pointer;">
                            <input type="checkbox" name="category[]" value="{{ $cat }}" {{ in_array($cat, $selectedCatList) ? 'checked' : '' }}>
                            <span>{{ $cat }}</span>
                        </label>
                    @endforeach
                </div>
            </details>

            <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.85rem; color: var(--text-muted); cursor: pointer;">
                <input type="checkbox" 
                       name="low_stock" 
                       value="1" 
                       {{ $currentLowStock ? 'checked' : '' }} 
                       onchange="this.form.submit()"
                       id="low-stock-checkbox">
                Hanya stok rendah
            </label>
        </div>

        <div class="filter-group">
            <div style="display: flex; align-items: center; gap: 0.35rem;">
                <label for="per-page-select" style="font-size: 0.825rem; color: var(--text-muted);">Tampilkan:</label>
                <select name="per_page" class="form-control" id="per-page-select" onchange="this.form.submit()" style="width: auto;">
                    <option value="10" {{ $currentPerPage == 10 ? 'selected' : '' }}>10 / hal</option>
                    <option value="20" {{ $currentPerPage == 20 ? 'selected' : '' }}>20 / hal</option>
                    <option value="50" {{ $currentPerPage == 50 ? 'selected' : '' }}>50 / hal</option>
                    <option value="100" {{ $currentPerPage == 100 ? 'selected' : '' }}>100 / hal</option>
                    <option value="200" {{ $currentPerPage == 200 ? 'selected' : '' }}>200 / hal</option>
                    <option value="500" {{ $currentPerPage == 500 ? 'selected' : '' }}>500 / hal</option>
                </select>
            </div>

            @if ($currentSearch || !empty($currentCategory) || $currentLowStock || $currentSort || $currentPerPage != 20)
                <a href="{{ route('inventory.index', ['warehouse' => $warehouseId]) }}" class="btn btn-secondary" id="btn-reset-filter">Reset</a>
            @endif
        </div>
    </form>

    <!-- Table -->
    <div class="table-container">
        <table class="custom-table" id="inventory-table">
            <thead>
                <tr>
                    @php
                        $makeSortUrl = function($field) use ($currentSort, $currentDir, $warehouseId) {
                            $nextDir = ($currentSort === $field && $currentDir === 'asc') ? 'desc' : 'asc';
                            return route('inventory.index', array_merge(request()->except(['cursor']), [
                                'warehouse' => $warehouseId,
                                'sort' => $field,
                                'dir' => $nextDir,
                            ]));
                        };
                    @endphp
                    <th>
                        <a href="{{ $makeSortUrl('sku') }}" class="sort-header-link {{ $currentSort === 'sku' ? 'sort-header-active' : '' }}" title="Sort SKU">
                            SKU / Entry
                            <span class="sort-icon">{{ $currentSort === 'sku' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                        </a>
                    </th>
                    <th>
                        <a href="{{ $makeSortUrl('name') }}" class="sort-header-link {{ $currentSort === 'name' ? 'sort-header-active' : '' }}" title="Sort Nama Barang">
                            Nama Barang
                            <span class="sort-icon">{{ $currentSort === 'name' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                        </a>
                    </th>
                    <th>
                        <a href="{{ $makeSortUrl('category') }}" class="sort-header-link {{ $currentSort === 'category' ? 'sort-header-active' : '' }}" title="Sort Kategori">
                            Kategori
                            <span class="sort-icon">{{ $currentSort === 'category' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                        </a>
                    </th>
                    <th>
                        <a href="{{ $makeSortUrl('quantity') }}" class="sort-header-link {{ $currentSort === 'quantity' ? 'sort-header-active' : '' }}" title="Sort Stok">
                            Stok Gudang
                            <span class="sort-icon">{{ $currentSort === 'quantity' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                        </a>
                    </th>
                    <th>Penyesuaian</th>
                    <th>
                        <a href="{{ $makeSortUrl('price') }}" class="sort-header-link {{ $currentSort === 'price' ? 'sort-header-active' : '' }}" title="Sort Harga">
                            Harga Satuan
                            <span class="sort-icon">{{ $currentSort === 'price' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                        </a>
                    </th>
                    <th>
                        <a href="{{ $makeSortUrl('location') }}" class="sort-header-link {{ $currentSort === 'location' ? 'sort-header-active' : '' }}" title="Sort Lokasi Rak">
                            Lokasi Rak
                            <span class="sort-icon">{{ $currentSort === 'location' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                        </a>
                    </th>
                    <th>
                        <a href="{{ $makeSortUrl('weight_kg') }}" class="sort-header-link {{ $currentSort === 'weight_kg' ? 'sort-header-active' : '' }}" title="Sort Berat (Num)">
                            Berat / Vol
                            <span class="sort-icon">{{ $currentSort === 'weight_kg' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                        </a>
                    </th>
                    <th>
                        <a href="{{ $makeSortUrl('expiry_date') }}" class="sort-header-link {{ $currentSort === 'expiry_date' ? 'sort-header-active' : '' }}" title="Sort Expired Date (DT)">
                            Exp / Inbound
                            <span class="sort-icon">{{ $currentSort === 'expiry_date' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                        </a>
                    </th>
                    <th>
                        <a href="{{ $makeSortUrl('supplier') }}" class="sort-header-link {{ $currentSort === 'supplier' ? 'sort-header-active' : '' }}" title="Sort Supplier">
                            Supplier
                            <span class="sort-icon">{{ $currentSort === 'supplier' ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                        </a>
                    </th>
                    @if(isset($customFieldDefs) && $customFieldDefs->isNotEmpty())
                        @foreach($customFieldDefs as $cdef)
                            <th>
                                <a href="{{ $makeSortUrl($cdef->name) }}" class="sort-header-link {{ $currentSort === $cdef->name ? 'sort-header-active' : '' }}" title="Sort {{ $cdef->label }}">
                                    {{ $cdef->label }}
                                    <span class="sort-icon">{{ $currentSort === $cdef->name ? ($currentDir === 'asc' ? '▲' : '▼') : '↕' }}</span>
                                </a>
                            </th>
                        @endforeach
                    @endif
                    <th>Atribut Custom</th>
                    <th style="text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr id="item-row-{{ $item->id }}">
                        <td>
                            <span class="sku-code">{{ $item->sku ?? 'NO-SKU' }}</span>
                            <div style="font-size: 0.725rem; color: var(--text-dim); margin-top: 2px;">Entry #{{ $item->id }}</div>
                        </td>
                        <td>
                            <div style="font-weight: 600; color: #ffffff;">{{ $item->name ?? '-' }}</div>
                            @if(!empty($item->description))
                                <div style="font-size: 0.775rem; color: var(--text-dim); max-width: 240px; text-overflow: ellipsis; overflow: hidden; white-space: nowrap; margin-top: 2px;">
                                    {{ $item->description }}
                                </div>
                            @endif
                        </td>
                        <td>
                            <span class="badge-category-text">{{ $item->category ?? 'Umum' }}</span>
                        </td>
                        <td>
                            @php
                                $qty = (int)($item->quantity ?? 0);
                                $min = (int)($item->min_stock ?? 0);
                                $isLow = $qty <= $min;
                            @endphp
                            @if($isLow)
                                <div class="stock-low-tag">
                                    {{ $qty }} {{ $item->unit ?? 'Pcs' }} (Stok Rendah)
                                </div>
                            @else
                                <span class="stock-normal-text">{{ $qty }} {{ $item->unit ?? 'Pcs' }}</span>
                            @endif
                        </td>
                        <td>
                            @if (!Auth::user()?->isAdminPlatform())
                                <div class="stock-stepper">
                                    <form action="{{ route('inventory.stock-out', $item->id) }}" method="POST" style="display:inline;">
                                        @csrf
                                        <button type="submit" class="stepper-btn" title="Kurangi Stok (-1)" id="btn-stock-minus-{{ $item->id }}">-</button>
                                    </form>
                                    <form action="{{ route('inventory.stock-in', $item->id) }}" method="POST" style="display:inline;">
                                        @csrf
                                        <button type="submit" class="stepper-btn" title="Tambah Stok (+1)" id="btn-stock-plus-{{ $item->id }}">+</button>
                                    </form>
                                </div>
                            @else
                                <span style="color: var(--text-dim);">-</span>
                            @endif
                        </td>
                        <td>
                            <span>Rp {{ number_format((int)($item->price ?? 0), 0, ',', '.') }}</span>
                        </td>
                        <td>
                            @php
                                $loc = $item->location ?? '-';
                                $locParts = explode('-', $loc, 2);
                            @endphp
                            @if(count($locParts) === 2)
                                <div style="color: #cbd5e1;">{{ trim($locParts[0]) }} -</div>
                                <div style="font-size: 0.8rem; color: var(--text-dim);">{{ trim($locParts[1]) }}</div>
                            @else
                                <span style="color: var(--text-muted);">{{ $loc }}</span>
                            @endif
                        </td>
                        <td>
                            <div style="font-size: 0.85rem; color: #38bdf8; font-weight: 600; font-family: 'JetBrains Mono', monospace;">
                                {{ isset($item->weight_kg) ? number_format((float)$item->weight_kg, 2) . ' kg' : '-' }}
                            </div>
                            @if(isset($item->volume_cbm))
                                <div style="font-size: 0.75rem; color: var(--text-dim); font-family: 'JetBrains Mono', monospace;">
                                    {{ number_format((float)$item->volume_cbm, 3) }} m³
                                </div>
                            @endif
                        </td>
                        <td>
                            @if(!empty($item->expiry_date))
                                <div style="font-size: 0.825rem; color: #fbbf24; font-family: 'JetBrains Mono', monospace;">
                                    Exp: {{ date('d M Y', strtotime($item->expiry_date)) }}
                                </div>
                            @elseif(!empty($item->received_at))
                                <div style="font-size: 0.825rem; color: var(--text-muted); font-family: 'JetBrains Mono', monospace;">
                                    In: {{ date('d M Y', strtotime($item->received_at)) }}
                                </div>
                            @else
                                <span style="color: var(--text-dim); font-size: 0.8rem;">-</span>
                            @endif
                        </td>
                        <td>
                            <span style="color: var(--text-muted);">{{ $item->supplier ?? '-' }}</span>
                        </td>
                        @if(isset($customFieldDefs) && $customFieldDefs->isNotEmpty())
                            @foreach($customFieldDefs as $cdef)
                                <td>
                                    @php
                                        $val = $item->{$cdef->name} ?? null;
                                    @endphp
                                    @if($val !== null && $val !== '')
                                        @if($cdef->type === 'boolean')
                                            <span style="font-size: 0.75rem; padding: 2px 8px; border-radius: 4px; font-weight: 600; background: {{ $val ? '#dcfce7; color: #15803d;' : '#fee2e2; color: #b91c1c;' }}">
                                                {{ $val ? 'Ya' : 'Tidak' }}
                                            </span>
                                        @elseif($cdef->type === 'date')
                                            <span style="font-family: 'JetBrains Mono', monospace; font-size: 0.825rem; color: #fbbf24;">
                                                {{ date('d M Y', strtotime($val)) }}
                                            </span>
                                        @elseif($cdef->type === 'number')
                                            <span style="font-family: 'JetBrains Mono', monospace; color: #38bdf8;">
                                                {{ is_numeric($val) ? number_format($val, str_contains((string)$val, '.') ? 2 : 0, ',', '.') : $val }}
                                            </span>
                                        @else
                                            <span style="color: var(--text-main);">{{ $val }}</span>
                                        @endif
                                    @else
                                        <span style="color: var(--text-dim); font-size: 0.8rem;">-</span>
                                    @endif
                                </td>
                            @endforeach
                        @endif
                        <td>
                            @php
                                $definedKeys = isset($customFieldDefs) ? $customFieldDefs->pluck('name')->toArray() : [];
                                $knownKeys = array_merge([
                                    'id', 'id_warehouse', 'name', 'sku', 'category', 'quantity', 'price', 'unit',
                                    'supplier', 'location', 'min_stock', 'weight_kg', 'volume_cbm', 'received_at',
                                    'expiry_date', 'description', 'batch_number', 'warranty_months', 'serial_number'
                                ], $definedKeys);

                                $extraAttrs = [];
                                foreach ((array)$item as $k => $v) {
                                    if (!in_array($k, $knownKeys) && $v !== null && $v !== '' && !is_array($v) && !is_object($v)) {
                                        $extraAttrs[$k] = $v;
                                    }
                                }
                            @endphp

                            @if(!empty($extraAttrs))
                                <div style="display: flex; flex-direction: column; gap: 0.25rem;">
                                    @foreach($extraAttrs as $eKey => $eVal)
                                        <span style="font-size: 0.725rem; background: #1e293b; color: #e2e8f0; padding: 2px 6px; border-radius: 4px; font-family: var(--font-mono); border: 1px solid #334155;" title="Atribut Custom Dynamic">
                                            <strong style="color: #f59e0b;">{{ ucwords(str_replace(['_', '-'], ' ', $eKey)) }}:</strong> {{ is_bool($eVal) ? ($eVal ? 'Ya' : 'Tidak') : (is_array($eVal) || is_object($eVal) ? json_encode($eVal) : $eVal) }}
                                        </span>
                                    @endforeach
                                </div>
                            @else
                                <span style="color: var(--text-dim); font-size: 0.8rem;">-</span>
                            @endif
                        </td>
                        <td style="text-align: right;">
                            <div style="display: inline-flex; gap: 0.35rem;">
                                <a href="{{ route('inventory.show', $item->id) }}" class="btn btn-secondary btn-sm" id="btn-show-{{ $item->id }}">
                                    Detail
                                </a>
                                @if (!Auth::user()?->isAdminPlatform())
                                    <a href="{{ route('inventory.edit', $item->id) }}" class="btn btn-secondary btn-sm" id="btn-edit-{{ $item->id }}">
                                        Edit
                                    </a>
                                @endif
                                @if (Auth::user()?->isAdminPerusahaan() || Auth::user()?->isAdminGudang())
                                    <form action="{{ route('inventory.destroy', $item->id) }}" method="POST" style="display: inline;" onsubmit="return confirm('Hapus barang ini dari StarDust Engine?');" id="form-delete-{{ $item->id }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm" title="Hapus">
                                            Hapus
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 12 + (isset($customFieldDefs) ? $customFieldDefs->count() : 0) }}" style="text-align: center; padding: 3rem; color: var(--text-muted);">
                            Tidak ada barang inventory yang ditemukan di {{ $activeWarehouse->name ?? 'Gudang' }}.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- StarDust Cursor Pagination -->
    @if ($nextCursor)
        <div style="margin-top: 1.5rem; text-align: center;">
            <a href="{{ route('inventory.index', array_merge(request()->all(), ['cursor' => $nextCursor, 'warehouse' => $warehouseId])) }}" class="btn btn-secondary" id="btn-next-cursor">
                Halaman Berikutnya →
            </a>
        </div>
    @endif
</div>
@endsection

