<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use App\Repositories\WarehouseRepository;
use App\Services\UserRegistrationService;
use App\Support\Tenant;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(
        private readonly WarehouseRepository $warehouseRepository,
        private readonly UserRegistrationService $registrationService,
    ) {}

    /**
     * Tampilkan halaman login.
     */
    public function showLoginForm()
    {
        if (Auth::check()) {
            return redirect(Auth::user()->dashboardRoute());
        }

        return view('auth.login');
    }

    /**
     * Tampilkan form registrasi user baru (khusus Admin).
     */
    public function showRegisterForm()
    {
        $authUser = Auth::user();
        $tenantId = Tenant::id();
        $warehouses = $this->warehouseRepository->listForTenant($tenantId);

        if ($authUser?->isAdminGudang()) {
            // Admin Gudang hanya melihat gudang penugasannya dan perusahaannya
            $warehouses = $this->warehouseRepository->listForUser($authUser, $tenantId);
            $companies = $authUser->company ? collect([$authUser->company]) : collect();
        } elseif ($authUser?->isAdminPerusahaan()) {
            // Admin Perusahaan hanya melihat perusahaan yang ia kelola
            $companies = $authUser->managedCompanies()->orderBy('name')->get();
        } else {
            $companies = Company::orderBy('name')->get();
        }

        $allowedRoles = $this->registrationService->allowedRolesFor($authUser);

        return view('auth.register', compact('warehouses', 'companies', 'allowedRoles'));
    }

    /**
     * Proses registrasi / simpan user baru oleh Admin.
     */
    public function register(Request $request)
    {
        $authUser = Auth::user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'role' => 'required|string|in:'.$this->registrationService->allowedRoleValidationRule($authUser),
            'company_id' => 'nullable|integer|exists:companies,id',
            'id_warehouse' => 'nullable|integer',
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar.',
            'role.required' => 'Peran (role) pengguna wajib dipilih.',
            'role.in' => 'Pilihan peran pengguna tidak valid.',
            'company_id.exists' => 'Perusahaan yang dipilih tidak valid.',
        ]);

        $result = $this->registrationService->register($validated, $authUser);
        $user = $result['user'];
        $roleLabel = $user->role_label;

        $message = "Pengguna baru {$user->name} ({$roleLabel}) berhasil didaftarkan!";

        if ($user->isAdminPerusahaan() && $user->company_id) {
            $message = "Admin Perusahaan {$user->name} berhasil didaftarkan dan ditugaskan ke perusahaan terkait!";
        } elseif ($user->isWarehouseScoped() && ! $user->id_warehouse) {
            $message = "Pengguna {$user->name} ({$roleLabel}) berhasil didaftarkan tanpa penugasan gudang. Anda dapat memberikan akses gudang di bawah ini.";
        }

        $message .= $result['resetLinkSent']
            ? " Tautan untuk mengatur password telah dikirim ke {$user->email}."
            : ' Namun email atur password gagal dikirim; minta pengguna memakai "Lupa password?" di halaman login.';

        $targetRoute = $authUser?->isAdminPlatform()
            ? route('platform.dashboard')
            : ($authUser?->isAdminPerusahaan() ? route('company.dashboard') : route('staff.index'));

        return redirect($targetRoute)
            ->with('success', $message);
    }

    /**
     * Proses autentikasi login pengguna.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $remember = $request->boolean('remember');

        if (Auth::attempt($credentials, $remember)) {
            $request->session()->regenerate();

            $user = Auth::user();
            if ($user->isWarehouseScoped()) {
                $staffWhId = DB::table('warehouse_staff')
                    ->where('user_id', $user->id)
                    ->value('warehouse_id');
                if ($staffWhId) {
                    session(['active_warehouse' => (int) $staffWhId]);
                } elseif ($user->id_warehouse) {
                    session(['active_warehouse' => (int) $user->id_warehouse]);
                } else {
                    session()->forget('active_warehouse');
                }

                // Admin Perusahaan: auto-pilih perusahaan jika hanya mengelola 1 perusahaan
                if ($user->isAdminPerusahaan()) {
                    $managed = $user->managedCompanies()->get();
                    if ($managed->count() === 1) {
                        session([Tenant::SESSION_KEY => $managed->first()->id]);
                    }
                }
            }

            return redirect()->intended($user->dashboardRoute())
                ->with('success', "Selamat datang kembali, {$user->name}!");
        }

        return back()->withErrors([
            'email' => 'Kredensial email atau password yang Anda masukkan salah.',
        ])->onlyInput('email');
    }

    /**
     * Proses logout pengguna.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Anda telah berhasil keluar dari sistem.');
    }

    /**
     * Tampilkan form "Lupa password".
     */
    public function showForgotPasswordForm()
    {
        return view('auth.forgot-password');
    }

    /**
     * Kirim tautan reset password ke email.
     */
    public function sendResetLink(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        try {
            Password::sendResetLink($request->only('email'));
        } catch (\Throwable $e) {
            report($e);
        }

        // Respons selalu sama agar email terdaftar tidak bisa ditebak.
        return back()->with('success', 'Jika email terdaftar, tautan untuk mengatur password telah dikirim.');
    }

    /**
     * Tampilkan form atur password baru (dari tautan email).
     */
    public function showResetPasswordForm(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    /**
     * Simpan password baru.
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => 'required|string|min:6|confirmed',
        ], [
            'email.required' => 'Email wajib diisi.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password, // di-hash otomatis oleh cast 'hashed'
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('success', 'Password berhasil diatur. Silakan login.');
        }

        return back()->withErrors([
            'email' => 'Tautan tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru lewat "Lupa password?".',
        ])->onlyInput('email');
    }

    /**
     * Switch Application Mode (Normal vs Testing) — Khusus Admin Platform
     */
    public function toggleAppMode(Request $request)
    {
        $user = Auth::user();
        if (! $user || ! $user->isAdminPlatform()) {
            abort(403, 'Akses ditolak. Hanya Admin Platform yang dapat mengubah mode aplikasi.');
        }

        $currentMode = session('app_mode', env('APP_MODE', 'normal'));
        $newMode = $currentMode === 'testing' ? 'normal' : 'testing';

        session(['app_mode' => $newMode]);

        return back()->with('success', 'Mode Aplikasi berhasil diubah menjadi: '.strtoupper($newMode));
    }
}
