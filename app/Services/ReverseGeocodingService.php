<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReverseGeocodingService
{
    /** @return array{address: string, city: string|null}|null */
    public function reverse(float $latitude, float $longitude): ?array
    {
        $cacheKey = 'gopam:reverse-address:'.hash('sha256', sprintf('%.5f,%.5f', $latitude, $longitude));
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['address'])) {
            return $cached;
        }

        try {
            return Cache::lock('gopam:nominatim:request-lock', 12)->block(7, function () use (
                $cacheKey,
                $latitude,
                $longitude,
            ): ?array {
                $cached = Cache::get($cacheKey);
                if (is_array($cached) && isset($cached['address'])) {
                    return $cached;
                }

                $lastRequestAt = (float) Cache::get('gopam:nominatim:last-request-at', 0);
                $waitMicroseconds = (int) max(0, (1.1 - (microtime(true) - $lastRequestAt)) * 1_000_000);
                if ($waitMicroseconds > 0) {
                    usleep($waitMicroseconds);
                }

                Cache::forever('gopam:nominatim:last-request-at', microtime(true));
                $response = Http::withUserAgent((string) config('services.gopam_geocoder.user_agent'))
                    ->acceptJson()
                    ->timeout((int) config('services.gopam_geocoder.timeout', 6))
                    ->get((string) config('services.gopam_geocoder.reverse_url'), [
                        'format' => 'jsonv2',
                        'lat' => $latitude,
                        'lon' => $longitude,
                        'zoom' => 18,
                        'addressdetails' => 1,
                        'accept-language' => 'id',
                    ]);

                if (! $response->successful()) {
                    Log::warning('Reverse geocoding provider returned an error.', [
                        'status' => $response->status(),
                    ]);

                    return null;
                }

                $addressData = $response->json('address', []);
                $address = trim((string) $response->json('display_name', ''));
                if ($address === '') {
                    Log::notice('Reverse geocoding provider returned no address for the selected point.');

                    return null;
                }

                $result = [
                    'address' => $address,
                    'city' => is_array($addressData)
                        ? ($addressData['city'] ?? $addressData['town'] ?? $addressData['village'] ?? $addressData['municipality'] ?? null)
                        : null,
                ];

                Cache::put($cacheKey, $result, now()->addDays(30));

                return $result;
            });
        } catch (Throwable $exception) {
            Log::warning('Reverse geocoding could not complete.', [
                'exception' => $exception::class,
            ]);

            return null;
        }
    }
}
