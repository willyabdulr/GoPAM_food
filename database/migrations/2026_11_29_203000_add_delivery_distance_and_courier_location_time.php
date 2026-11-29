<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('couriers', function (Blueprint $table): void {
            $table->timestamp('location_updated_at')->nullable();
        });

        Schema::table('food_orders', function (Blueprint $table): void {
            $table->decimal('delivery_distance_km', 8, 2)->nullable();
            $table->unsignedInteger('courier_earning')->default(0);
        });

        DB::table('food_orders')->where('courier_earning', 0)->update([
            'courier_earning' => DB::raw('delivery_fee'),
        ]);
    }

    public function down(): void
    {
        Schema::table('food_orders', function (Blueprint $table): void {
            $table->dropColumn(['delivery_distance_km', 'courier_earning']);
        });

        Schema::table('couriers', function (Blueprint $table): void {
            $table->dropColumn('location_updated_at');
        });
    }
};
