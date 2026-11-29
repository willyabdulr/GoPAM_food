<?php

namespace App\Services;

class CourierPayoutChannels
{
    /**
     * @return list<array{code: string, name: string, type: string}>
     */
    public function all(): array
    {
        return collect(config('services.gopam_payout.channels.banks', []))
            ->map(fn (array $channel): array => [
                'code' => $channel['code'],
                'name' => $channel['name'],
                'type' => 'bank',
            ])
            ->concat(collect(config('services.gopam_payout.channels.ewallets', []))
                ->map(fn (array $channel): array => [
                    'code' => $channel['code'],
                    'name' => $channel['name'],
                    'type' => 'e_wallet',
                ]))
            ->values()
            ->all();
    }

    /** @return array{code: string, name: string, routing_type: string, routing_value: string, type: string}|null */
    public function find(string $code): ?array
    {
        foreach (['banks' => 'bank', 'ewallets' => 'e_wallet'] as $group => $type) {
            foreach (config('services.gopam_payout.channels.'.$group, []) as $channel) {
                if ($channel['code'] === $code) {
                    return [...$channel, 'type' => $type];
                }
            }
        }

        return null;
    }
}
