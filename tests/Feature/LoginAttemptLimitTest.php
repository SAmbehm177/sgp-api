<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginAttemptLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_blocked_after_five_failed_attempts_with_retry_delay(): void
    {
        $user = User::factory()->create([
            'email' => 'utilisateur@example.com',
            'password' => Hash::make('MotDePasseValide!'),
        ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'mot-de-passe-invalide',
            ])->assertUnauthorized();
        }

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'MotDePasseValide!',
        ]);

        $response->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonStructure(['message', 'retry_after']);

        $this->assertGreaterThan(0, $response->json('retry_after'));
        $this->assertLessThanOrEqual(60, $response->json('retry_after'));
    }

    public function test_successful_login_clears_failed_attempts(): void
    {
        $user = User::factory()->create([
            'email' => 'utilisateur@example.com',
            'password' => Hash::make('MotDePasseValide!'),
        ]);

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'mot-de-passe-invalide',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'MotDePasseValide!',
        ])->assertOk();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'mot-de-passe-invalide',
            ])->assertUnauthorized();
        }
    }
}
