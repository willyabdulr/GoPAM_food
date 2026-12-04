<?php

namespace App\Services;

class EmailDeliveryStatus
{
    /** @return array{mailer: string, configured: bool, local_log: bool} */
    public function details(): array
    {
        $mailer = (string) config('mail.default', 'log');
        $configured = match ($mailer) {
            'smtp' => filled(config('mail.mailers.smtp.host'))
                && filled(config('mail.from.address'))
                && (int) config('mail.mailers.smtp.port', 0) > 0
                && filled(config('mail.mailers.smtp.username'))
                && filled(config('mail.mailers.smtp.password')),
            'resend' => filled(config('services.resend.key')) && filled(config('mail.from.address')),
            'postmark' => filled(config('services.postmark.key')) && filled(config('mail.from.address')),
            'ses', 'ses-v2' => filled(config('services.ses.key'))
                && filled(config('services.ses.secret'))
                && filled(config('mail.from.address')),
            'log', 'array', 'failover', 'roundrobin' => false,
            default => filled(config('mail.from.address')),
        };

        return [
            'mailer' => $mailer,
            'configured' => $configured,
            'local_log' => $mailer === 'log' && app()->environment('local'),
        ];
    }
}
