<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthProfileAccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_login_update_profile_and_delete_account(): void
    {
        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]);

        $register->assertCreated();

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'test@example.com',
            'password' => 'StrongPass123!',
        ]);

        $login->assertOk();
        $token = $login->json('token') ?? $login->json('data.token');
        $this->assertNotEmpty($token);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/profile', [
                'full_name' => 'Updated User',
                'company_name' => 'Acme Ltd',
            ])
            ->assertOk();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson('/api/v1/auth/account', [
                'password' => 'StrongPass123!',
            ])
            ->assertOk();

        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }
}