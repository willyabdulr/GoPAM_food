<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\Courier;
use App\Models\User;
use App\Services\EmailDeliveryStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['nullable', 'string', Rule::in(['customer', 'courier'])],
            'vehicle' => ['nullable', 'string', 'max:60', 'required_if:role,courier'],
            'plate_number' => ['nullable', 'string', 'max:15'],
        ]);

        $role = $data['role'] ?? 'customer';

        $user = DB::transaction(function () use ($data, $role): User {
            $user = User::query()->create([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'phone' => trim($data['phone']),
                'role' => $role,
                'password' => $data['password'],
            ]);

            if ($role === 'courier') {
                Courier::query()->create([
                    'user_id' => $user->id,
                    'name' => trim($data['name']),
                    'phone' => trim($data['phone']),
                    'vehicle' => trim($data['vehicle'] ?? '') ?: 'Motor',
                    'plate_number' => isset($data['plate_number'])
                        ? strtoupper(trim($data['plate_number']))
                        : null,
                ]);
            }

            return $user;
        });

        $mailStatus = app(EmailDeliveryStatus::class)->details();
        $notificationAccepted = false;
        try {
            $user->sendEmailVerificationNotification();
            $notificationAccepted = true;
        } catch (Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'message' => 'Akun berhasil dibuat. Verifikasi email sebelum masuk ke GoPAM.',
            'data' => [
                'requires_email_verification' => true,
                'email' => $user->email,
                'email_sent' => $mailStatus['configured'] && $notificationAccepted,
                'email_delivery_configured' => $mailStatus['configured'],
                'email_delivery_mode' => $mailStatus['local_log'] ? 'local_log' : $mailStatus['mailer'],
            ],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::query()->where('email', Str::lower($data['email']))->first();

        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Email atau kata sandi tidak sesuai.']]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => ['Akun ini dinonaktifkan. Hubungi administrator GoPAM.']]);
        }

        if ($user->role === 'admin') {
            throw ValidationException::withMessages(['email' => ['Akun administrator hanya dapat masuk melalui pusat admin web.']]);
        }

        if (in_array($user->role, ['customer', 'courier'], true) && ! $user->hasVerifiedEmail()) {
            $mailStatus = app(EmailDeliveryStatus::class)->details();

            return response()->json([
                'code' => 'email_not_verified',
                'message' => 'Verifikasi email terlebih dahulu sebelum masuk.',
                'data' => [
                    'email_delivery_configured' => $mailStatus['configured'],
                    'email_delivery_mode' => $mailStatus['local_log'] ? 'local_log' : $mailStatus['mailer'],
                ],
            ], 403);
        }

        return $this->issueToken($user, $data['device_name'] ?? 'Android');
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->userPayload($request->user())]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->role === 'customer', 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        $user->forceFill($data)->save();

        return response()->json(['data' => $this->userPayload($user->refresh())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->apiTokens()
            ->where('token_hash', hash('sha256', (string) $request->bearerToken()))
            ->delete();

        return response()->json(['message' => 'Anda sudah keluar.']);
    }

    private function issueToken(User $user, string $deviceName): JsonResponse
    {
        $plainTextToken = Str::random(80);

        ApiToken::query()->create([
            'user_id' => $user->id,
            'name' => $deviceName,
            'token_hash' => hash('sha256', $plainTextToken),
            'expires_at' => now()->addDays(30),
        ]);

        return response()->json([
            'data' => [
                'token' => $plainTextToken,
                'expires_at' => now()->addDays(30)->toIso8601String(),
                'user' => $this->userPayload($user),
            ],
        ]);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'address' => $user->address,
            'latitude' => $user->latitude === null ? null : (float) $user->latitude,
            'longitude' => $user->longitude === null ? null : (float) $user->longitude,
        ];
    }
}
