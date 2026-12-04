<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class TwoFactorController extends Controller
{
    public function settings(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->admin_two_factor_confirmed_at !== null) {
            return view('admin.security.two-factor', ['secret' => null, 'enabled' => true]);
        }

        $secret = $request->session()->get('pending_admin_two_factor_secret');
        if (! is_string($secret)) {
            $secret = $this->generateSecret();
            $request->session()->put('pending_admin_two_factor_secret', $secret);
        }

        return view('admin.security.two-factor', ['secret' => $secret, 'enabled' => false]);
    }

    public function confirmSetup(Request $request, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $secret = $request->session()->get('pending_admin_two_factor_secret');
        if (! is_string($secret) || ($counter = $this->matchingCounter($secret, $data['code'])) === null) {
            throw ValidationException::withMessages(['code' => 'Kode belum sesuai. Periksa jam perangkat dan coba lagi.']);
        }

        $user = $request->user();
        $user->forceFill([
            'admin_two_factor_secret' => $secret,
            'admin_two_factor_confirmed_at' => now(),
            'admin_two_factor_last_counter' => $counter,
        ])->save();
        $request->session()->forget('pending_admin_two_factor_secret');
        $request->session()->put('admin_two_factor_verified_for', $user->id);
        $activityLogger->record($user, 'admin.two_factor.enabled', 'Admin mengaktifkan autentikasi dua langkah.', User::class, $user->id);

        return redirect()->route('admin.security.two-factor.settings')->with('success', 'Autentikasi dua langkah sudah aktif.');
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        if ($request->user()->admin_two_factor_confirmed_at === null) {
            return redirect()->route('admin.security.two-factor.settings');
        }

        return view('admin.security.challenge');
    }

    public function verify(Request $request, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        $verifiedCounter = DB::transaction(function () use ($user, $data): ?int {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $counter = $this->matchingCounter($lockedUser->admin_two_factor_secret, $data['code']);
            if ($counter === null || $counter <= (int) $lockedUser->admin_two_factor_last_counter) {
                return null;
            }

            $lockedUser->forceFill(['admin_two_factor_last_counter' => $counter])->save();

            return $counter;
        });

        if ($verifiedCounter === null) {
            $activityLogger->record($user, 'admin.two_factor.failed', 'Kode autentikator admin tidak valid.', User::class, $user->id);

            throw ValidationException::withMessages(['code' => 'Kode tidak valid atau sudah pernah digunakan.']);
        }

        $request->session()->put('admin_two_factor_verified_for', $user->id);
        $activityLogger->record($user, 'admin.login', 'Admin berhasil masuk setelah verifikasi dua langkah.', User::class, $user->id);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function disable(Request $request, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
            'code' => ['required', 'digits:6'],
        ]);
        $user = $request->user();
        if (! Hash::check($data['password'], $user->password)
            || $this->matchingCounter($user->admin_two_factor_secret, $data['code']) === null) {
            throw ValidationException::withMessages(['password' => 'Kata sandi atau kode autentikator tidak sesuai.']);
        }

        $user->forceFill([
            'admin_two_factor_secret' => null,
            'admin_two_factor_confirmed_at' => null,
            'admin_two_factor_last_counter' => null,
        ])->save();
        $activityLogger->record($user, 'admin.two_factor.disabled', 'Admin menonaktifkan autentikasi dua langkah.', User::class, $user->id);

        return back()->with('success', 'Autentikasi dua langkah dinonaktifkan.');
    }

    private function generateSecret(): string
    {
        return $this->base32Encode(random_bytes(20));
    }

    private function matchingCounter(?string $secret, string $code): ?int
    {
        if ($secret === null) {
            return null;
        }

        $currentCounter = (int) floor(time() / 30);
        for ($counter = $currentCounter - 1; $counter <= $currentCounter + 1; $counter++) {
            if (hash_equals($this->totp($secret, $counter), $code)) {
                return $counter;
            }
        }

        return null;
    }

    private function totp(string $secret, int $counter): string
    {
        $key = $this->base32Decode($secret);
        $message = pack('N2', intdiv($counter, 0x100000000), $counter & 0xFFFFFFFF);
        $hash = hash_hmac('sha1', $message, $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    private function base32Encode(string $input): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($input) as $character) {
            $bits .= str_pad(decbin(ord($character)), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) === 5) {
                $encoded .= $alphabet[bindec($chunk)];
            }
        }

        return $encoded;
    }

    private function base32Decode(string $input): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split(strtoupper(rtrim($input, '='))) as $character) {
            $position = strpos($alphabet, $character);
            if ($position === false) {
                return '';
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $decoded .= chr(bindec($chunk));
            }
        }

        return $decoded;
    }
}
