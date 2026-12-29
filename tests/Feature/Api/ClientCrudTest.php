<?php

namespace Tests\Feature\Api;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClientCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_clients_endpoints(): void
    {
        $this->getJson('/api/v1/clients')->assertUnauthorized();
        $this->postJson('/api/v1/clients', [])->assertUnauthorized();
    }

    public function test_authenticated_user_can_create_list_show_update_and_delete_own_client(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $create = $this->postJson('/api/v1/clients', [
            'name' => 'Acme Engineering',
            'email' => 'billing@acme.test',
            'phone' => '+2348012345678',
            'address' => 'Victoria Island, Lagos',
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.name', 'Acme Engineering')
            ->assertJsonPath('data.email', 'billing@acme.test');

        $clientId = $create->json('data.id');

        $this->getJson('/api/v1/clients')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/v1/clients/{$clientId}")
            ->assertOk()
            ->assertJsonPath('data.id', $clientId);

        $this->patchJson("/api/v1/clients/{$clientId}", [
            'name' => 'Acme Cloud Ltd',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Acme Cloud Ltd');

        $this->deleteJson("/api/v1/clients/{$clientId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('clients', ['id' => $clientId]);
    }

    public function test_user_cannot_view_update_or_delete_another_users_client(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $client = Client::create([
            'user_id' => $owner->id,
            'name' => 'Private Client',
            'email' => 'private@example.com',
            'phone' => null,
            'address' => null,
        ]);

        Sanctum::actingAs($intruder);

        $this->getJson("/api/v1/clients/{$client->id}")->assertForbidden();
        $this->putJson("/api/v1/clients/{$client->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->deleteJson("/api/v1/clients/{$client->id}")->assertForbidden();

        $this->assertDatabaseHas('clients', [
            'id' => $client->id,
            'name' => 'Private Client',
        ]);
    }

    public function test_store_validates_required_fields_and_formats(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/clients', [
            'name' => '',
            'email' => 'not-an-email',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email']);
    }

    public function test_index_only_returns_authenticated_users_clients(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        Client::create(['user_id' => $userA->id, 'name' => 'A Client', 'email' => 'a@example.com']);
        Client::create(['user_id' => $userB->id, 'name' => 'B Client', 'email' => 'b@example.com']);

        Sanctum::actingAs($userA);

        $this->getJson('/api/v1/clients')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'A Client');
    }
}
