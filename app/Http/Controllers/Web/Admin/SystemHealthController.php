<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\WebhookEvent;
use App\Services\EmailDeliveryStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SystemHealthController extends Controller
{
    public function index(): View
    {
        $checks = [];
        $checks[] = $this->databaseCheck();
        $checks[] = $this->apiCheck();
        $checks[] = $this->gatewayCheck();
        $checks[] = $this->queueCheck();
        $checks[] = $this->sessionCheck();
        $checks[] = $this->webhookConfigCheck();
        $checks[] = $this->mailCheck();

        $webhooks = collect(['payment', 'payout'])->map(function (string $source): array {
            try {
                $latest = WebhookEvent::query()->where('source', $source)->where('verified', true)->latest('received_at')->first();
                $recentCount = WebhookEvent::query()->where('source', $source)->where('verified', true)
                    ->where('received_at', '>=', now()->subDay())->count();

                return ['source' => $source, 'latest' => $latest?->received_at, 'event' => $latest?->event, 'recent_count' => $recentCount];
            } catch (Throwable) {
                return ['source' => $source, 'latest' => null, 'event' => null, 'recent_count' => null];
            }
        });

        $overall = collect($checks)->contains(fn (array $check): bool => $check['status'] === 'error')
            ? 'error'
            : (collect($checks)->contains(fn (array $check): bool => $check['status'] === 'warning') ? 'warning' : 'ok');

        return view('admin.health.index', [
            'checks' => $checks,
            'webhooks' => $webhooks,
            'overall' => $overall,
            'checkedAt' => now(),
        ]);
    }

    /** @return array{label: string, status: string, detail: string} */
    private function databaseCheck(): array
    {
        try {
            DB::select('select 1');

            return ['label' => 'Database', 'status' => 'ok', 'detail' => 'Koneksi database berhasil.'];
        } catch (Throwable) {
            return ['label' => 'Database', 'status' => 'error', 'detail' => 'Koneksi database gagal. Periksa konfigurasi dan log server.'];
        }
    }

    /** @return array{label: string, status: string, detail: string} */
    private function apiCheck(): array
    {
        $apiRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_starts_with(ltrim($route->uri(), '/'), 'api/v1/'))
            ->count();

        return $apiRoutes > 0
            ? ['label' => 'API aplikasi', 'status' => 'ok', 'detail' => "Aplikasi merespons; {$apiRoutes} rute API v1 terdaftar."]
            : ['label' => 'API aplikasi', 'status' => 'error', 'detail' => 'Rute API v1 tidak ditemukan pada aplikasi ini.'];
    }

    /** @return array{label: string, status: string, detail: string} */
    private function gatewayCheck(): array
    {
        $baseUrl = rtrim((string) config('services.xendit.base_url'), '/');
        $secretConfigured = filled(config('services.xendit.secret_key'));
        if (! $secretConfigured) {
            return ['label' => 'Gateway Xendit', 'status' => 'warning', 'detail' => 'XENDIT_SECRET_KEY belum dikonfigurasi; koneksi gateway belum diuji.'];
        }

        if ($baseUrl === '') {
            return ['label' => 'Gateway Xendit', 'status' => 'error', 'detail' => 'URL API Xendit belum dikonfigurasi.'];
        }

        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(5)->get($baseUrl.'/');
            $networkStatus = $response->status() < 500 ? 'ok' : 'error';
            $detail = $networkStatus === 'ok'
                ? 'Endpoint Xendit dapat dijangkau melalui HTTPS. Keberadaan kunci API diperiksa, tetapi validitasnya tidak diuji.'
                : 'Endpoint Xendit merespons dengan gangguan server.';

            return ['label' => 'Gateway Xendit', 'status' => $networkStatus, 'detail' => $detail.' Pemeriksaan ini tidak membuat transaksi.'];
        } catch (Throwable) {
            return ['label' => 'Gateway Xendit', 'status' => 'error', 'detail' => 'Endpoint Xendit tidak dapat dijangkau saat diperiksa.'];
        }
    }

    /** @return array{label: string, status: string, detail: string} */
    private function queueCheck(): array
    {
        $driver = (string) config('queue.default');
        if ($driver === 'sync') {
            return ['label' => 'Antrean pekerjaan', 'status' => 'warning', 'detail' => 'Driver sync aktif; tugas dijalankan langsung saat permintaan diproses.'];
        }

        if ($driver === 'database') {
            try {
                if (! Schema::hasTable('jobs')) {
                    return ['label' => 'Antrean pekerjaan', 'status' => 'error', 'detail' => 'Tabel jobs belum tersedia untuk driver database.'];
                }
                $pending = DB::table('jobs')->count();
                $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null;
                $failedText = $failed === null ? ' Tabel failed_jobs belum tersedia.' : " {$failed} pekerjaan gagal tersimpan.";

                return ['label' => 'Antrean pekerjaan', 'status' => $failed === null || $failed > 0 ? 'warning' : 'ok', 'detail' => "Penyimpanan antrean terhubung; {$pending} pekerjaan menunggu.{$failedText} Status worker tidak dapat dibuktikan dari halaman ini."];
            } catch (Throwable) {
                return ['label' => 'Antrean pekerjaan', 'status' => 'error', 'detail' => 'Penyimpanan antrean database tidak dapat diperiksa.'];
            }
        }

        return ['label' => 'Antrean pekerjaan', 'status' => 'warning', 'detail' => "Driver {$driver} aktif; status worker perlu dipantau pada penyedia antrean."];
    }

    /** @return array{label: string, status: string, detail: string} */
    private function sessionCheck(): array
    {
        $driver = (string) config('session.driver');
        if ($driver !== 'database') {
            return ['label' => 'Sesi web admin', 'status' => 'warning', 'detail' => "Driver sesi {$driver} aktif; pencabutan sesi perangkat dari panel memerlukan driver database."];
        }

        try {
            if (! Schema::hasTable('sessions')) {
                return ['label' => 'Sesi web admin', 'status' => 'error', 'detail' => 'Driver database aktif tetapi tabel sessions belum tersedia.'];
            }
            DB::table('sessions')->limit(1)->get();

            return ['label' => 'Sesi web admin', 'status' => 'ok', 'detail' => 'Penyimpanan sesi database terhubung dan dapat dipakai untuk pencabutan sesi.'];
        } catch (Throwable) {
            return ['label' => 'Sesi web admin', 'status' => 'error', 'detail' => 'Tabel sessions tidak dapat diperiksa.'];
        }
    }

    /** @return array{label: string, status: string, detail: string} */
    private function webhookConfigCheck(): array
    {
        $payment = filled(config('services.xendit.payment_callback_token'));
        $payout = filled(config('services.xendit.callback_token'));
        try {
            $eventTable = Schema::hasTable('webhook_events');
        } catch (Throwable) {
            $eventTable = false;
        }
        $status = $payment && $payout && $eventTable ? 'ok' : 'warning';

        return [
            'label' => 'Konfigurasi dan log webhook',
            'status' => $status,
            'detail' => 'Payment: '.($payment ? 'token tersedia' : 'token belum tersedia').'; payout: '.($payout ? 'token tersedia' : 'token belum tersedia').'; tabel log: '.($eventTable ? 'siap' : 'belum tersedia').'.',
        ];
    }

    /** @return array{label: string, status: string, detail: string} */
    private function mailCheck(): array
    {
        $delivery = app(EmailDeliveryStatus::class)->details();
        if ($delivery['configured']) {
            return [
                'label' => 'Email verifikasi',
                'status' => 'ok',
                'detail' => "Mailer {$delivery['mailer']} dikonfigurasi. Pemeriksaan ini belum membuktikan email berhasil diterima pengguna.",
            ];
        }

        $detail = $delivery['mailer'] === 'log'
            ? 'MAIL_MAILER=log aktif. Tautan lokal tercatat di storage/logs/laravel.log; email nyata belum dikirim.'
            : "Mailer {$delivery['mailer']} belum siap mengirim email verifikasi. Periksa MAIL_* dan kredensial mailer.";

        return ['label' => 'Email verifikasi', 'status' => 'warning', 'detail' => $detail];
    }
}
