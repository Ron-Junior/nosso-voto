<?php

namespace Database\Seeders;

use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Seed or update the platform administrator account.
     */
    public function run(): void
    {
        PlatformSetting::current();

        User::query()->updateOrCreate(
            ['email' => (string) env('ADMIN_EMAIL', 'admin@nossovoto.com.br')],
            [
                'name' => (string) env('ADMIN_NAME', 'Admin Nosso Voto'),
                'password' => (string) env('ADMIN_PASSWORD', 'password'),
                'role' => User::ROLE_ADMIN,
                'city' => 'São Paulo',
                'state' => 'SP',
                'email_verified_at' => now(),
            ],
        );
    }
}
