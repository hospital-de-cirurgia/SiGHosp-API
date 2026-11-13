<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 50)->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('module', 50)->nullable()->index();
            $table->string('key')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('role_permission', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('user_role', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });

        $now = now();

        $adminId = DB::table('roles')->insertGetId([
            'name' => 'Administrador',
            'slug' => 'administrador',
            'description' => 'Acesso total ao sistema.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $operatorId = DB::table('roles')->insertGetId([
            'name' => 'Operador',
            'slug' => 'operador',
            'description' => 'Registra e consulta avaliações dos formulários vinculados.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $permissionRows = [
            ['module' => 'formularios', 'key' => 'formularios.forms.view', 'name' => 'Ver formulários'],
            ['module' => 'formularios', 'key' => 'formularios.forms.manage', 'name' => 'Gerenciar formulários'],
            ['module' => 'formularios', 'key' => 'formularios.evaluations.view', 'name' => 'Ver avaliações'],
            ['module' => 'formularios', 'key' => 'formularios.evaluations.manage', 'name' => 'Gerenciar avaliações'],
            ['module' => 'formularios', 'key' => 'formularios.sectors.manage', 'name' => 'Gerenciar setores'],
        ];

        $permissionIds = [];
        foreach ($permissionRows as $row) {
            $permissionIds[$row['key']] = DB::table('permissions')->insertGetId([
                ...$row,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Administrador: todas as permissions (bypass também no código; seed documenta o perfil).
        foreach ($permissionIds as $permissionId) {
            DB::table('role_permission')->insert([
                'role_id' => $adminId,
                'permission_id' => $permissionId,
            ]);
        }

        // Operador: ver forms + ver/gerenciar avaliações.
        foreach ([
            'formularios.forms.view',
            'formularios.evaluations.view',
            'formularios.evaluations.manage',
        ] as $key) {
            DB::table('role_permission')->insert([
                'role_id' => $operatorId,
                'permission_id' => $permissionIds[$key],
            ]);
        }

        // Sem lockout: quem já tem o módulo recebe operador.
        $userIds = DB::table('user_modules')->where('module', 'formularios')->pluck('user_id');
        foreach ($userIds as $userId) {
            DB::table('user_role')->insertOrIgnore([
                'user_id' => $userId,
                'role_id' => $operatorId,
            ]);
        }

        // Primeiro usuário do sistema vira administrador (além de operador se já tinha módulo).
        $firstUserId = DB::table('users')->orderBy('id')->value('id');
        if ($firstUserId) {
            DB::table('user_role')->insertOrIgnore([
                'user_id' => $firstUserId,
                'role_id' => $adminId,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_role');
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
