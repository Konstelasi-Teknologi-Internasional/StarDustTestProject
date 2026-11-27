<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class UserRegistrationService
{
    /**
     * Dapatkan daftar peran yang boleh didaftarkan berdasarkan aktor yang melakukan registrasi.
     *
     * @return UserRole[]
     */
    public function allowedRolesFor(?User $actor): array
    {
        if ($actor?->isAdminPlatform()) {
            return [
                UserRole::AdminPerusahaan,
            ];
        }

        if ($actor?->isAdminPerusahaan()) {
            return [
                UserRole::AdminGudang,
                UserRole::StaffGudang,
            ];
        }

        if ($actor?->isAdminGudang()) {
            return [
                UserRole::StaffGudang,
            ];
        }

        return [];
    }

    /**
     * Dapatkan string nilai peran untuk validasi form request.
     */
    public function allowedRoleValidationRule(?User $actor): string
    {
        if ($actor?->isAdminPlatform()) {
            return UserRole::AdminPerusahaan->value;
        }

        if ($actor?->isAdminPerusahaan()) {
            return implode(',', [UserRole::AdminGudang->value, UserRole::StaffGudang->value]);
        }

        if ($actor?->isAdminGudang()) {
            return UserRole::StaffGudang->value;
        }

        return '';
    }

    /**
     * Daftarkan user baru, assign tenant / gudang, dan kirimkan tautan setup password.
     *
     * @param  array{name: string, email: string, role: string, company_id?: int|null, id_warehouse?: int|null}  $data
     * @return array{user: User, resetLinkSent: bool}
     */
    public function register(array $data, ?User $actor): array
    {
        $warehouseId = ! empty($data['id_warehouse']) ? (int) $data['id_warehouse'] : null;

        if ($actor?->isAdminPlatform()) {
            // Admin Platform HANYA mendaftarkan Admin Perusahaan
            $roleEnum = UserRole::AdminPerusahaan;
            $companyId = ! empty($data['company_id']) ? (int) $data['company_id'] : null;
            if (! $companyId) {
                abort(422, 'Perusahaan wajib dipilih untuk pendaftaran Admin Perusahaan.');
            }
            $warehouseId = null; // Admin Perusahaan tidak terikat pada 1 gudang
        } elseif ($actor?->isAdminPerusahaan()) {
            // Admin Perusahaan HANYA mendaftarkan Admin Gudang & Staff Gudang
            $roleEnum = UserRole::tryFromLegacy($data['role']) ?? UserRole::StaffGudang;
            if ($roleEnum !== UserRole::AdminGudang && $roleEnum !== UserRole::StaffGudang) {
                abort(403, 'Admin Perusahaan hanya berwenang mendaftarkan Admin Gudang dan Staff Gudang.');
            }

            $companyId = ! empty($data['company_id']) ? (int) $data['company_id'] : null;
            if ($companyId && ! $actor->managedCompanies()->where('companies.id', $companyId)->exists()) {
                abort(403, 'Anda tidak berwenang mendaftarkan user ke perusahaan tersebut.');
            }
            $companyId = $companyId ?: ($actor->managedCompanies()->first()?->id);
        } elseif ($actor?->isAdminGudang()) {
            // Admin Gudang HANYA mendaftarkan Staff Gudang untuk gudang penugasannya
            $roleEnum = UserRole::tryFromLegacy($data['role']) ?? UserRole::StaffGudang;
            if ($roleEnum !== UserRole::StaffGudang) {
                abort(403, 'Admin Gudang hanya berwenang mendaftarkan Staff Gudang.');
            }

            $assignedWarehouseId = $actor->id_warehouse;
            if (! $assignedWarehouseId) {
                $assignedWarehouseId = DB::table('warehouse_staff')
                    ->where('user_id', $actor->id)
                    ->value('warehouse_id');
            }

            if (! empty($data['id_warehouse']) && (int) $data['id_warehouse'] !== (int) $assignedWarehouseId) {
                abort(403, 'Admin Gudang hanya dapat mendaftarkan staff pada gudang penugasannya.');
            }

            $warehouseId = $assignedWarehouseId ? (int) $assignedWarehouseId : null;
            $companyId = $actor->company_id;
        } else {
            abort(403, 'Peran Anda tidak memiliki izin untuk mendaftarkan akun baru.');
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Str::random(40),
            'role' => $roleEnum,
            'id_warehouse' => $warehouseId,
            'company_id' => $companyId,
        ]);

        if ($user->isAdminPerusahaan() && $companyId) {
            $user->managedCompanies()->syncWithoutDetaching([
                $companyId => ['access_level' => 'manager'],
            ]);
        } elseif ($warehouseId !== null) {
            DB::table('warehouse_staff')->updateOrInsert(
                [
                    'warehouse_id' => $warehouseId,
                    'user_id' => $user->id,
                ],
                [
                    'role' => $user->role->value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        $resetLinkSent = false;
        try {
            $status = Password::sendResetLink(['email' => $user->email]);
            $resetLinkSent = ($status === Password::RESET_LINK_SENT);
        } catch (\Throwable $e) {
            report($e);
        }

        return [
            'user' => $user,
            'resetLinkSent' => $resetLinkSent,
        ];
    }
}
