<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = trim((string) config('admin.email'));
        $password = (string) config('admin.password');

        if ($email === '' || $password === '') {
            throw new RuntimeException('Define ADMIN_EMAIL y ADMIN_PASSWORD en el archivo .env antes de ejecutar el seeder.');
        }

        User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Administrador',
                'password' => Hash::make($password),
                'is_active' => true,
            ],
        );
    }
}
