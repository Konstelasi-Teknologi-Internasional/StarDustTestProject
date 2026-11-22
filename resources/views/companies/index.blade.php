@extends('layouts.app')

@section('title', 'Daftarkan Perusahaan • StarDust')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Daftarkan Perusahaan</h1>
        <p class="page-subtitle">Daftarkan tenant perusahaan baru ke StarDust Engine dan kelola admin penanggung jawabnya</p>
    </div>
    @if (Auth::user()?->isAdminPlatform())
        <a href="{{ route('register') }}" class="btn btn-secondary" id="btn-daftarkan-admin-perusahaan">
            + Daftarkan Admin Perusahaan
        </a>
    @endif
</div>

<div class="panel" style="margin-bottom: 1.5rem;">
    <table style="width: 100%; border-collapse: collapse;">
        <thead>
            <tr style="text-align: left; border-bottom: 1px solid var(--border-color);">
                <th style="padding: 0.6rem;">ID (Tenant)</th>
                <th style="padding: 0.6rem;">Nama</th>
                <th style="padding: 0.6rem;">Kode</th>
                <th style="padding: 0.6rem;">Pengguna</th>
                <th style="padding: 0.6rem;"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($companies as $c)
                <tr style="border-bottom: 1px solid var(--border-color);">
                    <td style="padding: 0.6rem;">{{ $c->id }}</td>
                    <td style="padding: 0.6rem;">{{ $c->name }}</td>
                    <td style="padding: 0.6rem;">{{ $c->code }}</td>
                    <td style="padding: 0.6rem;">{{ $c->users_count }}</td>
                    <td style="padding: 0.6rem; text-align: right; display: flex; gap: 0.5rem; justify-content: flex-end; align-items: center;">
                        @if ($c->id === $activeId)
                            <span class="btn btn-secondary btn-sm" style="opacity: .7;">Aktif</span>
                        @else
                            <form action="{{ route('companies.select', $c) }}" method="POST" style="display:inline;">
                                @csrf
                                <button type="submit" class="btn btn-primary btn-sm">Pilih</button>
                            </form>
                        @endif
                        @if (Auth::user()?->isAdminPlatform())
                            <a href="{{ route('register') }}?company_id={{ $c->id }}&role=admin_perusahaan"
                               class="btn btn-secondary btn-sm"
                               title="Daftarkan Admin Perusahaan untuk {{ $c->name }}">
                                + Admin
                            </a>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

@if (Auth::user()?->isAdminPlatform())
<div class="panel" style="max-width: 650px;">
    <form action="{{ route('companies.store') }}" method="POST">
        @csrf
        <div style="font-weight: 600; margin-bottom: 1rem;">Form Pendaftaran Perusahaan Baru</div>
        <div style="display: flex; flex-direction: column; gap: 1rem; margin-bottom: 1.5rem;">
            <div>
                <label for="name" style="display:block; font-size:.85rem; color: var(--text-muted); margin-bottom:.4rem;">Nama Perusahaan *</label>
                <input type="text" name="name" id="name" class="form-control" value="{{ old('name') }}" required style="width:100%;">
                @error('name') <span style="color:#f87171; font-size:.8rem;">{{ $message }}</span> @enderror
            </div>
            <div>
                <label for="code" style="display:block; font-size:.85rem; color: var(--text-muted); margin-bottom:.4rem;">Kode *</label>
                <input type="text" name="code" id="code" class="form-control" value="{{ old('code') }}" required style="width:100%;">
                @error('code') <span style="color:#f87171; font-size:.8rem;">{{ $message }}</span> @enderror
            </div>
        </div>
        <button type="submit" class="btn btn-primary">+ Daftarkan Perusahaan</button>
    </form>
</div>
@endif
@endsection