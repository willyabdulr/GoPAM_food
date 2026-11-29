<?php

namespace App\Services;

use App\Models\FoodOrder;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class XenditPaymentSessionGateway
{
    /** @return array<string, mixed> */
    public function create(FoodOrder $order): array
    {
        $response = $this->request()
            ->post($this->url('/sessions'), [
                'reference_id' => $order->code,
                'session_type' => 'PAY',
                'mode' => 'PAYMENT_LINK',
                'amount' => (int) $order->grand_total,
                'currency' => 'IDR',
                'country' => 'ID',
                'locale' => 'id',
                'description' => 'Pembayaran pesanan '.$order->code,
                'metadata' => ['food_order_id' => (string) $order->id],
            ])
            ->throw()
            ->json();

        if (! is_array($response)) {
            throw new RuntimeException('Xendit tidak mengembalikan data sesi pembayaran.');
        }

        return $response;
    }

    /** @return array<string, mixed> */
    public function retrieve(string $sessionId): array
    {
        $response = $this->request()
            ->get($this->url('/sessions/'.$sessionId))
            ->throw()
            ->json();

        if (! is_array($response)) {
            throw new RuntimeException('Xendit tidak mengembalikan status sesi pembayaran.');
        }

        return $response;
    }

    /** @return array<string, mixed> */
    public function cancel(string $sessionId): array
    {
        $response = $this->request()
            ->post($this->url('/sessions/'.$sessionId.'/cancel'))
            ->throw()
            ->json();

        if (! is_array($response)) {
            throw new RuntimeException('Xendit tidak mengembalikan status pembatalan pembayaran.');
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        $secretKey = (string) config('services.xendit.secret_key');
        if ($secretKey === '') {
            throw new RuntimeException('XENDIT_SECRET_KEY belum dikonfigurasi.');
        }

        return Http::acceptJson()
            ->asJson()
            ->withBasicAuth($secretKey, '')
            ->timeout(20);
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.xendit.base_url'), '/').$path;
    }
}
