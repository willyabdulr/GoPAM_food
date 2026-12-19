<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request, AdminActivityLogger $activityLogger): RedirectResponse
    {
        // Keep web login consistent with the mobile API: users often paste an
        // email with surrounding spaces or different letter casing.
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            $admin = User::query()->where('email', $credentials['email'])->where('role', 'admin')->first();
            if ($admin !== null) {
                $activityLogger->record(
                    $admin,
                    'admin.login_failed',
                    'Percobaan login admin gagal.',
                    User::class,
                    $admin->id,
                );
            }

            return back()->withErrors(['email' => 'Email atau kata sandi tidak sesuai.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $user = $request->user();

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors(['email' => 'Akun ini dinonaktifkan. Hubungi administrator GoPAM.'])->onlyInput('email');
        }

        if (! in_array($user->role, ['restaurant_owner', 'admin'], true)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors(['email' => 'Login web hanya tersedia untuk pemilik restoran dan admin.'])->onlyInput('email');
        }

        $destination = $user->role === 'admin' ? route('admin.dashboard') : route('dashboard');

        if ($user->role === 'admin') {
            $activityLogger->record(
                $user,
                $user->admin_two_factor_confirmed_at ? 'admin.password_verified' : 'admin.login',
                $user->admin_two_factor_confirmed_at
                    ? 'Kata sandi admin terverifikasi; menunggu kode autentikator.'
                    : 'Admin berhasil masuk.',
                User::class,
                $user->id,
                ['remember' => $request->boolean('remember')],
            );

            if ($user->admin_two_factor_confirmed_at !== null) {
                $request->session()->forget('admin_two_factor_verified_for');

                return redirect()->route('admin.security.two-factor.challenge');
            }
        }

        return redirect()->to($destination);
    }

    public function logout(Request $request, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $user = $request->user();
        if ($user?->role === 'admin') {
            $activityLogger->record($user, 'admin.logout', 'Admin keluar dari panel.', User::class, $user->id);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
