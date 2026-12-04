<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('admin_role', 32)->nullable();
            $table->text('admin_two_factor_secret')->nullable();
            $table->timestamp('admin_two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('admin_two_factor_last_counter')->nullable();
        });

        DB::table('users')->where('role', 'admin')->update(['admin_role' => 'platform_admin']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'admin_role',
                'admin_two_factor_secret',
                'admin_two_factor_confirmed_at',
                'admin_two_factor_last_counter',
            ]);
        });
    }
};
