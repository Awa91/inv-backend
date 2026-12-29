<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductCrudAndAuthorizationTest extends TestCase

//Covers guest rejection, CRUD + search/pagination/infinite modes, atomic price history logging, stock adjustment validation (including negative-stock prevention), and 403 authorization across all ProductPolicy actions:

{
    use RefreshDatabase;

    public function test_guests_cannot_access_products_endpoints(): void
    {
        $this->getJson('/api/v1/products')->assertUnauthorized();
        $this->postJson('/api/v1/products', [])->assertUnauthorized();
        $this->getJson('/api/v1/products/1')->assertUnauthorized();
        $this->putJson('/api/v1/products/1', [])->assertUnauthorized();
        $this->deleteJson('/api/v1/products/1')->assertUnauthorized();
        $this->patchJson('/api/v1/products/1/price', [])->assertUnauthorized();
        $this->patchJson('/api/v1/products/1/stock', [])->assertUnauthorized();
    }

    public function test_owner_can_create_list_search_update_price_adjust_stock_and_delete_product(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        Sanctum::actingAs($user);

        $created = $this->postJson('/api/v1/products', [
            'name' => 'Barcode Scanner',
            'description' => 'Wireless USB scanner',
            'price' => 120.00,
            'initialStock' => 10,
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Barcode Scanner')
            ->assertJsonPath('data.initialStock', 10)
            ->assertJsonPath('data.stock', 10);

        $productId = $created->json('data.id');

        $this->getJson('/api/v1/products?search=Barcode&mode=pagination&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/products?mode=infinite&per_page=5')
            ->assertOk()
            ->assertJsonPath('data.0.id', $productId);

        $this->patchJson("/api/v1/products/{$productId}/price", [
            'newPrice' => 145.50,
            'reason' => 'Supplier price revision',
        ])->assertOk()
            ->assertJsonPath('data.price', 145.5)
            ->assertJsonCount(1, 'data.priceHistory')
            ->assertJsonPath('data.priceHistory.0.oldPrice', 120)
            ->assertJsonPath('data.priceHistory.0.newPrice', 145.5);

        $this->patchJson("/api/v1/products/{$productId}/stock", [
            'adjustment' => -4,
            'reason' => 'Order fulfillment',
        ])->assertOk()
            ->assertJsonPath('data.stock', 6)
            ->assertJsonCount(1, 'data.stockAdjustments')
            ->assertJsonPath('data.stockAdjustments.0.newStock', 6)
            ->assertJsonPath('data.stockAdjustments.0.adjustedByEmail', 'owner@example.com');

        $this->patchJson("/api/v1/products/{$productId}/stock", [
            'adjustment' => -50,
            'reason' => 'Oversell attempt',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['adjustment']);

        $this->putJson("/api/v1/products/{$productId}", [
            'name' => 'Barcode Scanner Pro',
            'description' => 'Updated description',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Barcode Scanner Pro');

        $this->deleteJson("/api/v1/products/{$productId}")
            ->assertOk();

        $this->assertDatabaseMissing('products', ['id' => $productId]);
    }

    public function test_other_user_receives_403_on_all_product_policy_actions(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $product = Product::create([
            'user_id' => $owner->id,
            'name' => 'Owner Product',
            'description' => 'Original description',
            'price' => 150.00,
            'initial_stock' => 20,
            'stock' => 20,
        ]);

        Sanctum::actingAs($intruder);

        $this->getJson("/api/v1/products/{$product->id}")->assertForbidden();
        $this->putJson("/api/v1/products/{$product->id}", [
            'name' => 'Hijacked Name',
            'description' => 'Hijacked description',
        ])->assertForbidden();
        $this->deleteJson("/api/v1/products/{$product->id}")->assertForbidden();
        $this->patchJson("/api/v1/products/{$product->id}/price", [
            'newPrice' => 1.00,
            'reason' => 'Unauthorized discount',
        ])->assertForbidden();
        $this->patchJson("/api/v1/products/{$product->id}/stock", [
            'adjustment' => -5,
            'reason' => 'Unauthorized shrinkage',
        ])->assertForbidden();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'user_id' => $owner->id,
            'name' => 'Owner Product',
            'price' => '150.00',
            'stock' => 20,
        ]);
    }
}