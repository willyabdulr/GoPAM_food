<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class EmailVerificationNotification extends Notification
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes((int) config('auth.verification.expire', 60)),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ],
        );

        return (new MailMessage)
            ->subject('Verifikasi email GoPAM food')
            ->greeting('Halo '.$notifiable->name.',')
            ->line('Terima kasih sudah membuat akun GoPAM food.')
            ->line('Verifikasi alamat email ini untuk mengaktifkan login aplikasi.')
            ->action('Verifikasi email', $verificationUrl)
            ->line('Tautan ini berlaku selama '.(int) config('auth.verification.expire', 60).' menit.')
            ->salutation('Salam, GoPAM food');
    }
}
