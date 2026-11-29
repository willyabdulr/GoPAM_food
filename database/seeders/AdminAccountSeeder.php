<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminAccountSeeder extends Seeder
{
    public function run(): void
    {
        $email = Str::lower(trim((string) config('services.gopam_admin.email')));
        $password = (string) config('services.gopam_admin.password');

        if ($email === '' || $password === '') {
            $this->command?->warn('Akun admin tidak dibuat. Atur GOPAM_ADMIN_EMAIL dan GOPAM_ADMIN_PASSWORD sebelum menjalankan seeder.');

            return;
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('GOPAM_ADMIN_EMAIL harus berisi alamat email yang valid.');
        }

        $admin = User::query()->firstOrCreate(['email' => $email], [
            'name' => 'Administrator GoPAM',
            'phone' => '0000000000',
            'role' => 'admin',
            'is_active' => true,
            'password' => $password,
        ]);

        if (! $admin->wasRecentlyCreated && $admin->role !== 'admin') {
            throw new \RuntimeException('GOPAM_ADMIN_EMAIL sudah digunakan akun dengan peran selain admin.');
        }

        if (! $admin->wasRecentlyCreated) {
            $admin->forceFill([
                'password' => $password,
                'is_active' => true,
            ])->save();
        }

        $this->command?->info('Akun pusat admin terkonfigurasi: '.$email);
    }
}
