<?php

namespace Tests\Feature\Api;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InvoiceControllerTest extends TestCase
{
    use RefreshDatabase;

    //Here is the adapted tests/Feature/Api/InvoiceControllerTest.php aligned with your /api/v1/invoices routes, InvoiceResource camelCase keys (taxAmount, discountedSubtotal, total), and Product schema (description, initial_stock).
    

    private function createTenantFixtures(): array
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $client = $this->createClientForUser($user, 'Acme Poultry Ltd');
        $otherClient = $this->createClientForUser($otherUser, 'Foreign Client');

        $productA = $this->createProductForUser($user, 'Layer Feed 25kg', '10000.00', 50);
        $productB = $this->createProductForUser($user, 'Broiler Starter', '8000.00', 30);
        $otherProduct = $this->createProductForUser($otherUser, 'Other Feed', '5000.00', 20);

        return compact(
            'user',
            'otherUser',
            'client',
            'otherClient',
            'productA',
            'productB',
            'otherProduct'
        );
    }

    private function createClientForUser(User $user, string $name): Client
    {
        $attributes = ['name' => $name];
        if (Schema::hasColumn('clients', 'user_id')) {
            $attributes['user_id'] = $user->id;
        }
        if (Schema::hasColumn('clients', 'email')) {
            $attributes['email'] = strtolower(str_replace(' ', '.', $name)).'@example.test';
        }

        return Client::create($attributes);
    }

    private function createProductForUser(User $user, string $name, string $price, int $stock): Product
    {
        $attributes = [
            'name' => $name,
            'description' => "{$name} inventory item",
            'price' => $price,
            'initial_stock' => $stock,
            'stock' => $stock,
        ];
        if (Schema::hasColumn('products', 'user_id')) {
            $attributes['user_id'] = $user->id;
        }

        return Product::create($attributes);
    }

    public function test_store_index_show_update_and_delete_sync_stock_and_tax_amounts(): void
    {
        $fixtures = $this->createTenantFixtures();
        /** @var User $user */
        $user = $fixtures['user'];
        /** @var Client $client */
        $client = $fixtures['client'];
        /** @var Product $productA */
        $productA = $fixtures['productA'];
        /** @var Product $productB */
        $productB = $fixtures['productB'];

        Sanctum::actingAs($user);

        // 1. CREATE: 2 * 10000 = 20000.00; 10% discount -> 18000.00; 7.5% VAT -> 1350.00; total -> 19350.00
        $createResponse = $this->postJson('/api/v1/invoices', [
            'title' => 'December Feed Order',
            'client_id' => $client->id,
            'due_date' => '2026-01-08',
            'notes' => 'Deliver to gate B',
            'discount_percentage' => 10,
            'status' => 'pending',
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 2],
            ],
            'taxes' => [
                ['name' => 'VAT', 'rate' => 7.5],
            ],
        ]);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.subtotal', '20000.00')
            ->assertJsonPath('data.discountedSubtotal', '18000.00')
            ->assertJsonPath('data.taxAmount', '1350.00')
            ->assertJsonPath('data.total', '19350.00')
            ->assertJsonPath('data.taxes.0.name', 'VAT')
            ->assertJsonPath('data.taxes.0.amount', '1350.00');

        $invoiceId = $createResponse->json('data.id');
        $itemAId = $createResponse->json('data.items.0.id');
        $taxId = $createResponse->json('data.taxes.0.id');

        $this->assertSame(48, $productA->fresh()->stock);

        // 2. INDEX: must return non-zero tax amount on each tax row (no missing invoice relation fallback)
        $indexResponse = $this->getJson('/api/v1/invoices?search=December');
        $indexResponse
            ->assertOk()
            ->assertJsonPath('data.0.id', $invoiceId)
            ->assertJsonPath('data.0.taxAmount', '1350.00')
            ->assertJsonPath('data.0.taxes.0.amount', '1350.00')
            ->assertJsonPath('data.0.total', '19350.00');

        // 3. SHOW: must match index tax amounts and hydrate item product details
        $showResponse = $this->getJson("/api/v1/invoices/{$invoiceId}");
        $showResponse
            ->assertOk()
            ->assertJsonPath('data.taxes.0.amount', '1350.00')
            ->assertJsonPath('data.items.0.product.name', 'Layer Feed 25kg')
            ->assertJsonPath('data.items.0.item_total', '20000.00');

        // 4. UPDATE: reduce productA qty 2 -> 1 (+1 stock => 49), add productB qty 3 (-3 stock => 27)
        // Subtotal: 10000 + 24000 = 34000.00; 10% discount -> 30600.00; 7.5% VAT -> 2295.00; total -> 32895.00
        $updateResponse = $this->putJson("/api/v1/invoices/{$invoiceId}", [
            'discount_percentage' => 10,
            'items' => [
                ['id' => $itemAId, 'product_id' => $productA->id, 'quantity' => 1],
                ['product_id' => $productB->id, 'quantity' => 3],
            ],
            'taxes' => [
                ['id' => $taxId, 'name' => 'VAT', 'rate' => 7.5],
            ],
        ]);

        $updateResponse
            ->assertOk()
            ->assertJsonPath('data.subtotal', '34000.00')
            ->assertJsonPath('data.discountedSubtotal', '30600.00')
            ->assertJsonPath('data.taxAmount', '2295.00')
            ->assertJsonPath('data.taxes.0.amount', '2295.00')
            ->assertJsonPath('data.total', '32895.00');

        $this->assertSame(49, $productA->fresh()->stock);
        $this->assertSame(27, $productB->fresh()->stock);

        // 5. UPDATE (item removal): drop productB so stock restores 27 -> 30
        $this->putJson("/api/v1/invoices/{$invoiceId}", [
            'items' => [
                ['id' => $itemAId, 'product_id' => $productA->id, 'quantity' => 1],
            ],
        ])->assertOk();

        $this->assertSame(30, $productB->fresh()->stock);
        $this->assertSame(49, $productA->fresh()->stock);

        // 6. DELETE: restore productA stock 49 -> 50 and remove invoice
        $this->deleteJson("/api/v1/invoices/{$invoiceId}")->assertNoContent();

        $this->assertSame(50, $productA->fresh()->stock);
        $this->assertDatabaseMissing('invoices', ['id' => $invoiceId]);
    }

    public function test_store_rejects_foreign_client_or_product_ids(): void
    {
        $fixtures = $this->createTenantFixtures();
        /** @var User $user */
        $user = $fixtures['user'];
        /** @var Client $otherClient */
        $otherClient = $fixtures['otherClient'];
        /** @var Product $otherProduct */
        $otherProduct = $fixtures['otherProduct'];

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/invoices', [
            'client_id' => $otherClient->id,
            'due_date' => '2026-01-08',
            'items' => [
                ['product_id' => $otherProduct->id, 'quantity' => 1],
            ],
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['client_id', 'items.0.product_id']);

        $this->assertSame(20, $otherProduct->fresh()->stock);
        $this->assertSame(0, Invoice::count());
    }

    public function test_other_user_cannot_view_update_or_delete_another_users_invoice(): void
    {
        $fixtures = $this->createTenantFixtures();
        /** @var User $userA */
        $userA = $fixtures['user'];
        /** @var User $userB */
        $userB = $fixtures['otherUser'];
        /** @var Client $clientA */
        $clientA = $fixtures['client'];
        /** @var Product $productA */
        $productA = $fixtures['productA'];
        /** @var Product $productB */
        $productB = $fixtures['productB'];

        Sanctum::actingAs($userA);
        $createResponse = $this->postJson('/api/v1/invoices', [
            'title' => 'User A Private Invoice',
            'client_id' => $clientA->id,
            'due_date' => '2026-01-15',
            'notes' => 'Confidential',
            'discount_percentage' => 5,
            'status' => 'pending',
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 3],
            ],
            'taxes' => [
                ['name' => 'VAT', 'rate' => 7.5],
            ],
        ])->assertCreated();

        $invoiceId = $createResponse->json('data.id');
        $itemId = $createResponse->json('data.items.0.id');

        Sanctum::actingAs($userB);
        $this->getJson("/api/v1/invoices/{$invoiceId}")->assertForbidden();
        $this->putJson("/api/v1/invoices/{$invoiceId}", [
            'title' => 'Hijacked Title',
            'items' => [
                ['id' => $itemId, 'product_id' => $productB->id, 'quantity' => 1],
            ],
        ])->assertForbidden();
        $this->deleteJson("/api/v1/invoices/{$invoiceId}")->assertForbidden();

        $this->assertDatabaseHas('invoices', [
            'id' => $invoiceId,
            'user_id' => $userA->id,
            'title' => 'User A Private Invoice',
        ]);
        $this->assertSame(47, $productA->fresh()->stock);
        $this->assertSame(30, $productB->fresh()->stock);
    }

    public function test_index_excludes_other_users_invoices(): void
    {
        $fixtures = $this->createTenantFixtures();
        /** @var User $userA */
        $userA = $fixtures['user'];
        /** @var User $userB */
        $userB = $fixtures['otherUser'];
        /** @var Client $clientA */
        $clientA = $fixtures['client'];
        /** @var Product $productA */
        $productA = $fixtures['productA'];

        Sanctum::actingAs($userA);
        $invoiceId = $this->postJson('/api/v1/invoices', [
            'title' => 'Tenant A Only',
            'client_id' => $clientA->id,
            'due_date' => '2026-01-20',
            'items' => [
                ['product_id' => $productA->id, 'quantity' => 1],
            ],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($userB);
        $response = $this->getJson('/api/v1/invoices')->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertNotContains($invoiceId, $ids);
    }
}