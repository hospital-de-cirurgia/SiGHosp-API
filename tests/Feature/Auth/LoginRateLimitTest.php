<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginRateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_rate_limited_after_too_many_attempts(): void
    {
        User::factory()->create([
            'username' => 'rate.limited',
            'password' => 'secret-password',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'username' => 'rate.limited',
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [
            'username' => 'rate.limited',
            'password' => 'wrong-password',
        ])
            ->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['message', 'retry_after']);
    }

    public function test_successful_login_still_works_under_limit(): void
    {
        User::factory()->create([
            'username' => 'ok.user',
            'password' => 'secret-password',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'username' => 'ok.user',
            'password' => 'secret-password',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'user']])
            ->assertJsonPath('data.user.username', 'ok.user');
    }
}
