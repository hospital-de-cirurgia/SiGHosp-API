<?php

namespace Tests\Feature\Formularios;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\InteractsWithModules;
use Tests\TestCase;

class SectorApiTest extends TestCase
{
    use InteractsWithModules;
    use RefreshDatabase;

    public function test_admin_lists_and_creates_sectors(): void
    {
        $admin = $this->actingAsAdmin();
        Sanctum::actingAs($admin);

        $this->makeSector('ALA A');

        $this->getJson('/api/v1/formularios/sectors')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'ALA A');

        $this->postJson('/api/v1/formularios/sectors', ['name' => 'uti norte'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'UTI NORTE');
    }

    public function test_operator_cannot_create_sector(): void
    {
        Sanctum::actingAs($this->actingAsOperator());

        $this->postJson('/api/v1/formularios/sectors', ['name' => 'BLOQUEADO'])
            ->assertForbidden();
    }
}
