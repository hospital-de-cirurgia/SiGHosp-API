<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $credentials = config('auth.bootstrap_admin', []);
        if (empty($credentials['username']) && empty($credentials['email']) && empty($credentials['password'])) {
            return;
        }

        $credentials = Validator::make($credentials, [
            'username' => ['required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email'],
            'password' => ['required', 'string', 'min:12'],
        ])->validate();

        DB::transaction(function () use ($credentials): void {
            if (User::query()->whereRaw('LOWER(username) = ?', [mb_strtolower($credentials['username'])])->exists()
                || User::query()->where('email', $credentials['email'])->exists()) {
                return;
            }

            $admin = User::query()->create([
                ...$credentials,
                'name' => 'Administrador',
            ]);
            $admin->modules()->createMany([
                ['module' => 'formularios'],
                ['module' => 'dashboards'],
            ]);
            $admin->assignRole(Role::ADMIN);
        });
    }
}
