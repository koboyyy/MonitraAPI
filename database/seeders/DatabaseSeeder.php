<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('app.admin.password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Atur ADMIN_PASSWORD sebelum menjalankan seeder.');
        }

        User::query()->firstOrCreate(
            ['username' => config('app.admin.username')],
            [
                'name' => config('app.admin.name'),
                'email' => config('app.admin.email'),
                'phone' => config('app.admin.phone'),
                'password' => $password,
                'role' => Role::Admin,
                'is_active' => true,
                'must_change_password' => true,
            ],
        );

        if (app()->environment(['local', 'testing'])) {
            $this->call(DevelopmentDataSeeder::class);
        }
    }
}
