<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatrimonioModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_requires_authentication(): void
    {
        $this->getJson('/api/v1/patrimonio/overview')->assertUnauthorized();
    }

    public function test_module_requires_access_and_appears_in_the_catalog_when_granted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->getJson('/api/v1/modules')
            ->assertOk()
            ->assertJsonMissing(['id' => 'patrimonio']);
        $this->getJson('/api/v1/patrimonio/overview')->assertForbidden();

        $user->modules()->create(['module' => 'patrimonio']);

        $this->getJson('/api/v1/modules')
            ->assertOk()
            ->assertJsonFragment([
                'id' => 'patrimonio',
                'name' => 'Patrimônio',
                'base_path' => '/api/v1/patrimonio',
            ]);
        $this->getJson('/api/v1/patrimonio/overview')
            ->assertOk()
            ->assertJsonPath('data.name', 'Patrimônio');
    }
}
