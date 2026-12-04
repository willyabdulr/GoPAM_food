<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('restaurant_promotions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->string('code', 40)->nullable()->unique();
            $table->string('discount_type', 20);
            $table->unsignedInteger('discount_value');
            $table->unsignedInteger('minimum_subtotal')->default(0);
            $table->unsignedInteger('maximum_discount')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedInteger('usage_limit')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['restaurant_id', 'is_active', 'starts_at', 'ends_at']);
        });

        Schema::create('restaurant_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('business_date');
            $table->string('description', 120);
            $table->unsignedInteger('amount');
            $table->timestamps();

            $table->index(['restaurant_id', 'business_date']);
        });

        Schema::table('food_orders', function (Blueprint $table): void {
            $table->foreignId('promotion_id')->nullable()->constrained('restaurant_promotions')->nullOnDelete();
            $table->string('promotion_title', 100)->nullable();
            $table->string('promotion_code', 40)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('food_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn(['promotion_title', 'promotion_code']);
        });

        Schema::dropIfExists('restaurant_expenses');
        Schema::dropIfExists('restaurant_promotions');
    }
};
