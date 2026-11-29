<?php

namespace App\Services;

use App\Models\Courier;
use App\Models\FoodOrder;

class DeliveryArrivalGuard
{
    public function rejectionReason(FoodOrder $order, Courier $courier, GeoDistanceCalculator $distanceCalculator): ?string
    {
        if ($order->delivery_latitude === null || $order->delivery_longitude === null) {
            return 'Pesanan belum memiliki titik GPS tujuan. Hubungi pelanggan untuk memperbarui alamat dan titik peta.';
        }

        if (
            $courier->latitude === null
            || $courier->longitude === null
            || $courier->location_updated_at === null
        ) {
            return 'Lokasi GPS kurir belum diterima. Aktifkan GPS dan tunggu posisi terbaru terkirim.';
        }

        $maxAgeMinutes = max(1, (int) config('services.gopam_delivery.location_max_age_minutes', 2));
        if ($courier->location_updated_at->lt(now()->subMinutes($maxAgeMinutes))) {
            return 'Lokasi GPS kurir sudah kedaluwarsa. Aktifkan GPS dan coba lagi setelah posisi diperbarui.';
        }

        $distanceMeters = $distanceCalculator->kilometers(
            (float) $courier->latitude,
            (float) $courier->longitude,
            (float) $order->delivery_latitude,
            (float) $order->delivery_longitude,
        ) * 1000;
        $arrivalRadius = max(30, (int) config('services.gopam_delivery.arrival_radius_meters', 150));

        if ($distanceMeters > $arrivalRadius) {
            return 'Belum sampai tujuan. Jarak GPS kurir sekitar '.(int) ceil($distanceMeters)
                .' meter; tombol tiba aktif dalam '.$arrivalRadius.' meter dari pelanggan.';
        }

        return null;
    }
}
