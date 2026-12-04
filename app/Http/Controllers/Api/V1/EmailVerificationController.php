<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmailDeliveryStatus;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Throwable;

class EmailVerificationController extends Controller
{
    public function resend(Request $request, EmailDeliveryStatus $mailStatus): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = Str::lower(trim($data['email']));
        $user = User::query()
            ->where('email', $email)
            ->whereIn('role', ['customer', 'courier'])
            ->first();

        if ($user !== null && ! $user->hasVerifiedEmail()) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $delivery = $mailStatus->details();

        return response()->json([
            'message' => 'Jika email terdaftar dan belum terverifikasi, instruksi verifikasi akan dikirim.',
            'data' => [
                'email_delivery_configured' => $delivery['configured'],
                'email_delivery_mode' => $delivery['local_log'] ? 'local_log' : $delivery['mailer'],
            ],
        ], 202);
    }

    public function verify(Request $request, string $id, string $hash): Response
    {
        $invalid = fn () => response()->view('auth.email-verification', [
            'verified' => false,
            'title' => 'Tautan tidak berlaku',
            'message' => 'Tautan verifikasi tidak valid atau sudah kedaluwarsa. Kembali ke aplikasi untuk meminta tautan baru.',
        ], 403);

        if (! $request->hasValidSignature()) {
            return $invalid();
        }

        $user = User::query()->find($id);
        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $invalid();
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return response()->view('auth.email-verification', [
            'verified' => true,
            'title' => 'Email berhasil diverifikasi',
            'message' => 'Akun GoPAM Anda sudah aktif. Kembali ke aplikasi dan masuk menggunakan email serta kata sandi Anda.',
        ]);
    }
}
