<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'mode' => ['nullable', 'in:pagination,infinite'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = $validated['per_page'] ?? 15;
        $mode = $validated['mode'] ?? 'pagination';

        $query = Product::query()
            ->forUser($request->user()->id)
            ->search($validated['search'] ?? null)
            ->orderBy('id');

        if ($mode === 'infinite') {
            return ProductResource::collection($query->cursorPaginate($perPage));
        }

        return ProductResource::collection($query->paginate($perPage));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'initialStock' => ['required', 'integer', 'min:0'],
        ]);

        $product = Product::create([
            'user_id' => $request->user()->id,
            'name' => $validated['name'],
            'description' => $validated['description'],
            'price' => $validated['price'],
            'initial_stock' => $validated['initialStock'],
            'stock' => $validated['initialStock'],
        ]);

        return (new ProductResource($product))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, Product $product): ProductResource
    {
        $this->authorize('view', $product);

        $product->load(['priceHistories', 'stockAdjustments']);

        return new ProductResource($product);
    }

    public function update(Request $request, Product $product): ProductResource
    {
        $this->authorize('update', $product);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
        ]);

        $userId = $request->user()->id;

        DB::transaction(function () use ($product, $userId, $validated) {
            $lockedProduct = Product::query()
                ->forUser($userId)
                ->lockForUpdate()
                ->findOrFail($product->id);

            $lockedProduct->update([
                'name' => $validated['name'],
                'description' => $validated['description'],
            ]);
        });

        return new ProductResource($product->fresh(['priceHistories', 'stockAdjustments']));
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        $this->authorize('delete', $product);

        $userId = $request->user()->id;

        DB::transaction(function () use ($product, $userId) {
            $lockedProduct = Product::query()
                ->forUser($userId)
                ->lockForUpdate()
                ->findOrFail($product->id);

            $lockedProduct->delete();
        });

        return response()->json([
            'message' => 'Product deleted.',
        ], 200);
    }

    public function updatePrice(Request $request, Product $product): ProductResource
    {
        $this->authorize('updatePrice', $product);

        $validated = $request->validate([
            'newPrice' => ['required', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $userId = $request->user()->id;

        DB::transaction(function () use ($product, $userId, $validated) {
            $lockedProduct = Product::query()
                ->forUser($userId)
                ->lockForUpdate()
                ->findOrFail($product->id);

            $oldPrice = $lockedProduct->price;
            $newPrice = round((float) $validated['newPrice'], 2);

            $lockedProduct->update(['price' => $newPrice]);

            $lockedProduct->priceHistories()->create([
                'old_price' => $oldPrice,
                'new_price' => $newPrice,
                'reason' => $validated['reason'],
                'change_date' => now(),
            ]);
        });

        return new ProductResource($product->fresh(['priceHistories', 'stockAdjustments']));
    }

    public function adjustStock(Request $request, Product $product): ProductResource
    {
        $this->authorize('adjustStock', $product);

        $validated = $request->validate([
            'adjustment' => ['required', 'integer', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $user = $request->user();

        DB::transaction(function () use ($product, $user, $validated) {
            $lockedProduct = Product::query()
                ->forUser($user->id)
                ->lockForUpdate()
                ->findOrFail($product->id);

            $newStock = $lockedProduct->stock + (int) $validated['adjustment'];

            if ($newStock < 0) {
                throw ValidationException::withMessages([
                    'adjustment' => ["Stock cannot be negative. Current stock is {$lockedProduct->stock}."],
                ]);
            }

            $lockedProduct->update(['stock' => $newStock]);

            $lockedProduct->stockAdjustments()->create([
                'adjustment' => (int) $validated['adjustment'],
                'new_stock' => $newStock,
                'reason' => $validated['reason'],
                'adjusted_by_email' => $user->email,
            ]);
        });

        return new ProductResource($product->fresh(['priceHistories', 'stockAdjustments']));
    }
}
