<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeleteAccountValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_is_required_for_direct_account_deletion(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson('/api/v1/auth/account', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_deletion_request_requires_valid_email(): void
    {
        $this->postJson('/api/v1/privacy/account-deletion-requests', [
            'email' => 'not-an-email',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_deletion_confirmation_requires_token(): void
    {
        $this->postJson('/api/v1/privacy/account-deletion-requests/confirm', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['token']);
    }
}