<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Models\Sector;
use Tests\TestCase;

class AdminUsersApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_operator_cannot_access_admin_users(): void
    {
        $operator = User::factory()->create();
        $operator->modules()->create(['module' => 'formularios']);
        $operator->assignRole(Role::OPERATOR);

        $this->actingAs($operator)
            ->getJson('/api/v1/admin/users')
            ->assertForbidden();
    }

    public function test_admin_can_list_and_create_users(): void
    {
        $admin = User::factory()->create();
        $admin->modules()->create(['module' => 'formularios']);
        $admin->assignRole(Role::ADMIN);

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/users', [
                'name' => 'Ana Silva',
                'username' => 'ana.silva',
                'email' => 'ana.silva@example.com',
                'password' => 'senha-segura',
                'sector_id' => Sector::query()->create(['name' => 'UNIDADE A', 'active' => true])->id,
                'role' => Role::OPERATOR,
                'modules' => ['formularios'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.username', 'ana.silva')
            ->assertJsonPath('data.roles.0', Role::OPERATOR);

        $this->assertDatabaseHas('users', ['username' => 'ana.silva']);
        $this->assertDatabaseHas('user_modules', [
            'user_id' => User::query()->where('username', 'ana.silva')->value('id'),
            'module' => 'formularios',
        ]);
    }

    public function test_admin_can_sync_user_forms(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::ADMIN);

        $formA = Form::query()->create([
            'name' => 'Checklist A',
            'active' => true,
            'created_by' => $admin->id,
        ]);
        $formB = Form::query()->create([
            'name' => 'Checklist B',
            'active' => true,
            'created_by' => $admin->id,
        ]);

        $created = $this->actingAs($admin)
            ->postJson('/api/v1/admin/users', [
                'name' => 'Bruno Costa',
                'username' => 'bruno.costa',
                'password' => 'senha-segura',
                'sector_id' => Sector::query()->create(['name' => 'UNIDADE A', 'active' => true])->id,
                'role' => Role::OPERATOR,
                'modules' => ['formularios'],
                'form_ids' => [$formA->id],
            ])
            ->assertCreated()
            ->assertJsonPath('data.form_ids.0', $formA->id)
            ->json('data');

        $this->assertDatabaseHas('form_user', [
            'user_id' => $created['id'],
            'form_id' => $formA->id,
        ]);

        $this->actingAs($admin)
            ->putJson('/api/v1/admin/users/'.$created['id'], [
                'form_ids' => [$formB->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.form_ids.0', $formB->id);

        $this->assertDatabaseMissing('form_user', [
            'user_id' => $created['id'],
            'form_id' => $formA->id,
        ]);
        $this->assertDatabaseHas('form_user', [
            'user_id' => $created['id'],
            'form_id' => $formB->id,
        ]);
    }
}
