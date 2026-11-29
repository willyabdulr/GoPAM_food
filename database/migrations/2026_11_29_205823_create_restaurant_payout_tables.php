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
        Schema::create('restaurant_payout_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('channel_code', 40);
            $table->string('channel_type', 20);
            $table->string('channel_name', 80);
            $table->string('account_holder_name', 120);
            $table->text('account_number');
            $table->char('account_number_hash', 64);
            $table->char('account_number_last_four', 4);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['restaurant_id', 'channel_code', 'account_number_hash'], 'restaurant_payout_account_unique');
            $table->index(['restaurant_id', 'is_active', 'is_default']);
        });

        Schema::create('restaurant_payouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('restaurant_payout_account_id')->nullable()
                ->constrained('restaurant_payout_accounts')->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('status', 24)->default('processing')->index();
            $table->string('provider', 30)->default('xendit');
            $table->string('reference_id', 100)->unique();
            $table->string('idempotency_key', 100);
            $table->string('provider_idempotency_key', 100)->unique();
            $table->string('provider_payout_id', 120)->nullable()->unique();
            $table->string('provider_status', 50)->nullable();
            $table->string('failure_code', 100)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['restaurant_id', 'idempotency_key'], 'restaurant_payout_idempotency_unique');
            $table->index(['restaurant_id', 'status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('restaurant_payouts');
        Schema::dropIfExists('restaurant_payout_accounts');
    }
};
