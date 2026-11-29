<?php

namespace App\Services;

use App\Models\Courier;
use App\Models\CourierPayout;
use App\Models\CourierPayoutAccount;
use App\Models\Restaurant;
use App\Models\RestaurantPayout;
use App\Models\RestaurantPayoutAccount;
use Illuminate\Support\Facades\Http;

class XenditPayoutGateway
{
    /** @return array<string, mixed> */
    public function create(
        CourierPayout $payout,
        Courier $courier,
        CourierPayoutAccount $account,
        array $channel,
    ): array {
        return $this->send(
            $payout->reference_id,
            $payout->provider_idempotency_key,
            $payout->amount,
            $courier->name,
            $courier->phone,
            $courier->home_address,
            null,
            $account,
            $channel,
            'EMPLOYEE',
            'DELIVERY',
        );
    }

    /** @return array<string, mixed> */
    public function createForRestaurant(
        RestaurantPayout $payout,
        Restaurant $restaurant,
        RestaurantPayoutAccount $account,
        array $channel,
    ): array {
        return $this->send(
            $payout->reference_id,
            $payout->provider_idempotency_key,
            $payout->amount,
            $restaurant->owner?->name ?? $restaurant->name,
            $restaurant->phone,
            $restaurant->address,
            $restaurant->city,
            $account,
            $channel,
            'BUSINESS_PARTNER',
            'TRADES',
        );
    }

    /**
     * @param CourierPayoutAccount|RestaurantPayoutAccount $account
     * @param array<string, mixed> $channel
     * @return array<string, mixed>
     */
    private function send(
        string $referenceId,
        string $idempotencyKey,
        int $amount,
        string $recipientName,
        string $recipientPhone,
        string $recipientAddress,
        ?string $recipientCity,
        CourierPayoutAccount|RestaurantPayoutAccount $account,
        array $channel,
        string $relationship,
        string $purposeCode,
    ): array {
        $nameParts = preg_split('/\s+/', trim($recipientName), 2) ?: [];
        $firstName = mb_substr($nameParts[0] ?? $recipientName, 0, 50);
        $surname = mb_substr($nameParts[1] ?? $firstName, 0, 50);
        $phone = preg_replace('/\D+/', '', $recipientPhone) ?? '';
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }

        $payload = [
            'reference_id' => $referenceId,
            'recipient' => [
                'type' => 'INDIVIDUAL',
                'given_name' => $firstName,
                'surname' => $surname,
                'relationship' => $relationship,
                'details' => [
                    'personal_mobile_number' => '+'.$phone,
                ],
                'address' => [
                    'country' => 'ID',
                    'street_line_1' => mb_substr($recipientAddress, 0, 255),
                    'city' => $recipientCity,
                ],
                'account_details' => [
                    'currency' => 'IDR',
                    'account_country' => 'ID',
                    'account_holder_name' => $account->account_holder_name,
                    'account_number' => $account->account_number,
                    'routing_type_1' => $channel['routing_type'],
                    'routing_value_1' => $channel['routing_value'],
                ],
            ],
            'payout_details' => [
                'source_currency' => 'IDR',
                'source_amount' => $amount,
                'destination_currency' => 'IDR',
            ],
            'source_of_fund' => 'BUSINESS_REVENUE',
            'purpose_code' => $purposeCode,
            'description' => 'GoPAM '.$referenceId,
        ];

        return Http::acceptJson()
            ->withBasicAuth((string) config('services.xendit.secret_key'), '')
            ->withHeaders([
                'api-version' => config('services.xendit.api_version'),
                'idempotency-key' => $idempotencyKey,
            ])
            ->timeout(20)
            ->post(rtrim((string) config('services.xendit.base_url'), '/').'/v3/payouts', $payload)
            ->throw()
            ->json() ?? [];
    }
}
