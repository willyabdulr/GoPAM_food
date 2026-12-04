<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 40)->index();
            $table->string('event', 120)->nullable();
            $table->string('reference', 120)->nullable()->index();
            $table->boolean('verified')->default(false)->index();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->char('payload_hash', 64)->nullable();
            $table->timestamp('received_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
