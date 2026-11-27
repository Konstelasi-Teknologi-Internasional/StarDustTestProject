@extends('layouts.app')

@php
    $actor = Auth::user();
    $isPlatform = $actor?->isAdminPlatform();
    $isAdminGudang = $actor?->isAdminGudang();
@endphp

@section('title', ($isPlatform ? 'Daftarkan Admin Perusahaan' : ($isAdminGudang ? 'Tambah Staff Gudang' : 'Daftarkan Admin / Staff Gudang')) . ' - StarDust')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">
            {{ $isPlatform ? 'Daftarkan Admin Perusahaan' : ($isAdminGudang ? 'Tambah Staff Gudang Baru' : 'Daftarkan Admin / Staff Gudang') }}
        </h1>
        <p class="page-subtitle">
            @if ($isPlatform)
                Pendaftaran akun pimpinan perusahaan dan penugasan ke tenant oleh Administrator Platform
            @elseif ($isAdminGudang)
                Pendaftaran personil staf operasional baru untuk gudang penugasan Anda
            @else
                Pendaftaran personil pengelola gudang oleh Admin Perusahaan
            @endif
        </p>
    </div>
</div>

<div class="panel" style="max-width: 680px; margin: 0 auto;">
    @if ($errors->any())
        <div class="alert alert-danger" style="margin-bottom: 1.5rem;">
            {{ $errors->first() }}
        </div>
    @endif

    <form action="{{ route('register.post') }}" method="POST" id="form-admin-register">
        @csrf

        <div class="form-group" style="margin-bottom: 1.25rem;">
            <label for="name" class="form-label" style="display: block; margin-bottom: 0.5rem; font-weight: 600;">Nama Lengkap</label>
            <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" required autofocus placeholder="Contoh: Budi Santoso" style="width: 100%;">
        </div>

        <div class="form-group" style="margin-bottom: 1.25rem;">
            <label for="email" class="form-label" style="display: block; margin-bottom: 0.5rem; font-weight: 600;">Email</label>
            <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" required placeholder="user@stardust.com" style="width: 100%;">
        </div>

        <div class="form-group" style="margin-bottom: 1.25rem;">
            <label for="role" class="form-label" style="display: block; margin-bottom: 0.5rem; font-weight: 600;">Peran Pengguna (Role)</label>
            <select id="role" name="role" class="form-control" required style="width: 100%; cursor: pointer;">
                @foreach ($allowedRoles as $roleOption)
                    <option value="{{ $roleOption->value }}" {{ old('role', request()->query('role', $roleOption->value)) === $roleOption->value ? 'selected' : '' }}>
                        {{ $roleOption->label() }}
                    </option>
                @endforeach
            </select>
        </div>

        @if(!empty($companies) && $companies->isNotEmpty() && !$isAdminGudang)
            <div class="form-group" style="margin-bottom: 1.25rem;" id="group-company">
                <label for="company_id" class="form-label" style="display: block; margin-bottom: 0.5rem; font-weight: 600;">Perusahaan / Tenant</label>
                <select id="company_id" name="company_id" class="form-control" style="width: 100%; cursor: pointer;">
                    @foreach ($companies as $c)
                        <option value="{{ $c->id }}" {{ old('company_id', request()->query('company_id', \App\Support\Tenant::id())) == $c->id ? 'selected' : '' }}>
                            {{ $c->name }} ({{ $c->code }})
                        </option>
                    @endforeach
                </select>
                <small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 0.25rem;">
                    {{ $isPlatform ? 'Pilih perusahaan yang akan dikelola oleh Admin Perusahaan ini.' : 'Perusahaan tempat staf bertugas.' }}
                </small>
            </div>
        @endif

        @if ($isAdminGudang)
            @php
                $assignedWh = $warehouses->first();
            @endphp
            <div class="form-group" style="margin-bottom: 1.25rem;">
                <label class="form-label" style="display: block; margin-bottom: 0.5rem; font-weight: 600;">Gudang Penugasan</label>
                <input type="hidden" name="id_warehouse" value="{{ $assignedWh?->id ?? $actor->id_warehouse }}">
                <input type="text" class="form-control" value="{{ $assignedWh?->name ?? 'Gudang Penugasan' }}" readonly style="width: 100%; background: var(--bg-surface); opacity: 0.85;">
                <small style="color: #64748b; font-size: 0.8rem; display: block; margin-top: 0.25rem;">
                    Staf baru akan otomatis ditugaskan ke gudang ini.
                </small>
            </div>
        @elseif (! $isPlatform)
            <div class="form-group" style="margin-bottom: 1.25rem;">
                <label for="id_warehouse" class="form-label" style="display: block; margin-bottom: 0.5rem; font-weight: 600;">Gudang Penugasan (Opsional)</label>
                <select id="id_warehouse" name="id_warehouse" class="form-control" style="width: 100%; cursor: pointer;">
                    <option value="">-- Pilih Gudang (Jika Ada) --</option>
                    @foreach ($warehouses as $w)
                        <option value="{{ $w->id }}" {{ old('id_warehouse') == $w->id ? 'selected' : '' }}>
                            {{ $w->name }} @if(!empty($w->code)) ({{ $w->code }}) @endif
                        </option>
                    @endforeach
                </select>
            </div>
        @endif

        <p style="margin-bottom: 1.5rem; color: #6b7280; font-size: 0.9rem;">
            Password tidak perlu diisi. Pengguna akan menerima email berisi tautan untuk mengatur password sendiri.
        </p>
        <div style="display: flex; gap: 1rem; align-items: center; justify-content: flex-end;">
            <a href="{{ $isPlatform ? route('platform.dashboard') : ($isAdminGudang ? route('staff.index') : route('company.dashboard')) }}" class="btn btn-secondary">Batal</a>
            <button type="submit" class="btn btn-primary" id="btn-submit-register">{{ $isAdminGudang ? '+ Tambah Staff Gudang' : 'Daftarkan Akun' }}</button>
        </div>
    </form>
</div>
@endsection
