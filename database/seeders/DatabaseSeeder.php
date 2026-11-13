<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Administrador',
                'email' => 'admin@formularios.local',
                'password' => 'Formularios@2026',
            ],
        );

        $admin->modules()->firstOrCreate(['module' => 'formularios']);
        $admin->modules()->firstOrCreate(['module' => 'dashboards']);
        $admin->assignRole(\App\Models\Role::ADMIN);
    }
}
