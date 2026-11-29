<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'gopam_geocoder' => [
        'reverse_url' => env('GOPAM_REVERSE_GEOCODER_URL', 'https://nominatim.openstreetmap.org/reverse'),
        'user_agent' => env('GOPAM_MAP_USER_AGENT', 'GoPAM-food/1.0 ('.env('APP_URL', 'http://localhost').')'),
        'timeout' => (int) env('GOPAM_GEOCODER_TIMEOUT', 6),
    ],

    'gopam_admin' => [
        'email' => env('GOPAM_ADMIN_EMAIL'),
        'password' => env('GOPAM_ADMIN_PASSWORD'),
    ],

    'gopam_delivery' => [
        'base_fee' => (int) env('GOPAM_DELIVERY_BASE_FEE', 4000),
        'per_km_fee' => (int) env('GOPAM_DELIVERY_PER_KM_FEE', 2000),
        'minimum_fee' => (int) env('GOPAM_DELIVERY_MINIMUM_FEE', 6000),
        'route_factor' => (float) env('GOPAM_DELIVERY_ROUTE_FACTOR', 1.25),
        'arrival_radius_meters' => (int) env('GOPAM_DELIVERY_ARRIVAL_RADIUS_METERS', 150),
        'location_max_age_minutes' => (int) env('GOPAM_COURIER_LOCATION_MAX_AGE_MINUTES', 2),
    ],

    'gopam_payout' => [
        'enabled' => (bool) env('GOPAM_PAYOUTS_ENABLED', false),
        'minimum_withdrawal' => (int) env('GOPAM_PAYOUT_MINIMUM', 10000),
        'channels' => [
            'banks' => [
                ['code' => 'ID_BCA', 'name' => 'BCA', 'routing_type' => 'SWIFT', 'routing_value' => 'CENAIDJA'],
                ['code' => 'ID_BRI', 'name' => 'BRI', 'routing_type' => 'SWIFT', 'routing_value' => 'BRINIDJA'],
                ['code' => 'ID_BNI', 'name' => 'BNI', 'routing_type' => 'SWIFT', 'routing_value' => 'BNINIDJA'],
                ['code' => 'ID_MANDIRI', 'name' => 'Mandiri', 'routing_type' => 'SWIFT', 'routing_value' => 'BMRIIDJA'],
                ['code' => 'ID_BSI', 'name' => 'Bank Syariah Indonesia', 'routing_type' => 'SWIFT', 'routing_value' => 'BSMDIDJA'],
                ['code' => 'ID_CIMB', 'name' => 'CIMB Niaga', 'routing_type' => 'SWIFT', 'routing_value' => 'BNIAIDJA'],
                ['code' => 'ID_PERMATA', 'name' => 'Permata Bank', 'routing_type' => 'SWIFT', 'routing_value' => 'BBBAIDJA'],
                ['code' => 'ID_DANAMON', 'name' => 'Bank Danamon', 'routing_type' => 'SWIFT', 'routing_value' => 'BDINIDJA'],
            ],
            'ewallets' => [
                ['code' => 'ID_GOPAY', 'name' => 'GoPay', 'routing_type' => 'WALLET', 'routing_value' => 'ID_GOPAY'],
                ['code' => 'ID_OVO', 'name' => 'OVO', 'routing_type' => 'WALLET', 'routing_value' => 'ID_OVO'],
                ['code' => 'ID_DANA', 'name' => 'DANA', 'routing_type' => 'WALLET', 'routing_value' => 'ID_DANA'],
                ['code' => 'ID_LINKAJA', 'name' => 'LinkAja', 'routing_type' => 'WALLET', 'routing_value' => 'ID_LINKAJA'],
                ['code' => 'ID_SHOPEEPAY', 'name' => 'ShopeePay', 'routing_type' => 'WALLET', 'routing_value' => 'ID_SHOPEEPAY'],
            ],
        ],
    ],

    'xendit' => [
        'secret_key' => env('XENDIT_SECRET_KEY'),
        'callback_token' => env('XENDIT_PAYOUT_CALLBACK_TOKEN'),
        'payment_callback_token' => env('XENDIT_PAYMENT_CALLBACK_TOKEN'),
        'base_url' => env('XENDIT_API_URL', 'https://api.xendit.co'),
        'api_version' => env('XENDIT_PAYOUT_API_VERSION', '2025-09-01'),
    ],

];
