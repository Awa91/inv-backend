<?php

namespace Tests\Feature\Api;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InvoiceCrudAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_invoices_endpoints(): void
    {
        $this->getJson('/api/v1/invoices')->assertUnauthorized();
        $this->postJson('/api/v1/invoices', [])->assertUnauthorized();
        $this->getJson('/api/v1/invoices/1')->assertUnauthorized();
        $this->putJson('/api/v1/invoices/1', [])->assertUnauthorized();
        $this->deleteJson('/api/v1/invoices/1')->assertUnauthorized();
    }

    public function test_owner_can_create_list_filter_update_and_delete_invoice_with_totals(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $client = Client::create([
            'user_id' => $user->id,
            'name' => 'Acme Corp',
            'email' => 'billing@acme.test',
        ]);
        $product = Product::create([
            'user_id' => $user->id,
            'name' => 'Cloud Seat',
            'description' => 'Monthly license',
            'price' => 100.00,
            'initial_stock' => 50,
            'stock' => 50,
        ]);

        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/invoices', [
            'title' => 'January Retainer',
            'client_id' => $client->id,
            'due_date' => '2026-01-31',
            'discount_percentage' => 10,
            'status' => 'draft',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'taxes' => [
                ['name' => 'VAT', 'rate' => 7.5],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.subtotal', '200.00')
            ->assertJsonPath('data.discountedSubtotal', '180.00')
            ->assertJsonPath('data.taxAmount', '13.50')
            ->assertJsonPath('data.total', '193.50');

        $invoiceId = $created->json('data.id');

        $this->getJson('/api/v1/invoices?status=draft&search=Retainer')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->putJson("/api/v1/invoices/{$invoiceId}", [
            'status' => 'pending',
            'discount_percentage' => 0,
        ])->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total', '215.00');

        $this->deleteJson("/api/v1/invoices/{$invoiceId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('invoices', ['id' => $invoiceId]);
    }

    public function test_other_user_cannot_view_update_or_delete_another_users_invoice(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $client = Client::create([
            'user_id' => $owner->id,
            'name' => 'Owner Client',
            'email' => 'owner-client@example.test',
        ]);

        $invoice = Invoice::create([
            'user_id' => $owner->id,
            'client_id' => $client->id,
            'title' => 'Private Invoice',
            'date' => '2026-12-31',
            'due_date' => '2027-01-15',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($intruder);

        $this->getJson("/api/v1/invoices/{$invoice->id}")->assertForbidden();
        $this->putJson("/api/v1/invoices/{$invoice->id}", ['title' => 'Hijacked'])->assertForbidden();
        $this->deleteJson("/api/v1/invoices/{$invoice->id}")->assertForbidden();
    }

    public function test_store_rejects_foreign_client_or_foreign_product(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $foreignClient = Client::create([
            'user_id' => $other->id,
            'name' => 'Other Client',
            'email' => 'other@example.test',
        ]);
        $foreignProduct = Product::create([
            'user_id' => $other->id,
            'name' => 'Other Product',
            'description' => 'Desc',
            'price' => 50.00,
            'initial_stock' => 5,
            'stock' => 5,
        ]);

        Sanctum::actingAs($user);

        $this->postJson('/api/v1/invoices', [
            'client_id' => $foreignClient->id,
            'due_date' => '2026-01-31',
            'items' => [
                ['product_id' => $foreignProduct->id, 'quantity' => 1],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['client_id', 'items.0.product_id']);
    }
}
