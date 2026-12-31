<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function hydrateRelations(Invoice $invoice): Invoice
    {
        $invoice->loadMissing(['client', 'items.product', 'taxes']);

        foreach ($invoice->items as $item) {
            $item->setRelation('invoice', $invoice);
        }

        foreach ($invoice->taxes as $tax) {
            $tax->setRelation('invoice', $invoice);
        }

        return $invoice;
    }

    public function create(User $user, array $data): Invoice
    {
        return DB::transaction(function () use ($user, $data) {
            $setting = UserSetting::query()->where('user_id', $user->id)->first();
            $profile = $user->profile;

            $invoice = Invoice::create([
                'user_id' => $user->id,
                'client_id' => $data['client_id'],
                'title' => $data['title'] ?? null,
                'status' => $data['status'] ?? 'draft',
                'date' => $data['date'] ?? now()->toDateString(),
                'due_date' => $data['due_date'],
                'payment_date' => $data['payment_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'discount_percentage' => $data['discount_percentage'] ?? 0,
                'company_name' => $data['companyName']
                    ?? $data['company_name']
                    ?? $setting?->company_name
                    ?? $profile?->company_name
                    ?? $user->name,
                'brand_color' => $data['brandColor']
                    ?? $data['brand_color']
                    ?? $setting?->brand_color
                    ?? '#10B981',
                'currency' => strtoupper(
                    (string) ($data['currency'] ?? $setting?->currency ?? 'NGN')
                ),
                'issuer_name' => $data['issuerName']
                    ?? $data['issuer_name']
                    ?? $setting?->issuer_name
                    ?? $user->name,
                'issuer_title' => $data['issuerTitle']
                    ?? $data['issuer_title']
                    ?? $setting?->issuer_title,
                'account_name' => $data['accountName']
                    ?? $data['account_name']
                    ?? $setting?->account_name,
                'account_number' => $data['accountNumber']
                    ?? $data['account_number']
                    ?? $setting?->account_number,
                'invoice_footer' => $data['invoiceFooter']
                    ?? $data['invoice_footer']
                    ?? $setting?->invoice_footer,
                'logo_path' => null,
                'signature_path' => null,
            ]);

            /** @var Filesystem $disk */
            $disk = Storage::disk('public');
            $logoSnapshotPath = $this->snapshotAsset($disk, $setting?->logo_path, "invoices/{$invoice->id}/logo");
            $signatureSnapshotPath = $this->snapshotAsset($disk, $setting?->signature_path, "invoices/{$invoice->id}/signature");

            if ($logoSnapshotPath !== null || $signatureSnapshotPath !== null) {
                $invoice->forceFill([
                    'logo_path' => $logoSnapshotPath,
                    'signature_path' => $signatureSnapshotPath,
                ])->save();
            }

            $items = is_array($data['items'] ?? null) ? $data['items'] : [];
            if ($items !== []) {
                $this->applyStockDeltas($user->id, [], $items);
                $invoice->items()->createMany($items);
            }

            if (! empty($data['taxes']) && is_array($data['taxes'])) {
                $invoice->taxes()->createMany($this->normalizeTaxes($data['taxes']));
            }

            return $this->hydrateRelations($invoice->fresh());
        });
    }

    public function update(Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            $updatePayload = [
                'client_id' => $data['client_id'] ?? $invoice->client_id,
                'title' => array_key_exists('title', $data) ? $data['title'] : $invoice->title,
                'status' => $data['status'] ?? $invoice->status,
                'date' => $data['date'] ?? $invoice->date,
                'due_date' => array_key_exists('due_date', $data) ? $data['due_date'] : $invoice->due_date,
                'payment_date' => array_key_exists('payment_date', $data) ? $data['payment_date'] : $invoice->payment_date,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $invoice->notes,
                'discount_percentage' => $data['discount_percentage'] ?? $invoice->discount_percentage,
            ];

            if ($invoice->status === 'draft') {
                $map = [
                    'company_name' => ['companyName', 'company_name'],
                    'brand_color' => ['brandColor', 'brand_color'],
                    'currency' => ['currency'],
                    'issuer_name' => ['issuerName', 'issuer_name'],
                    'issuer_title' => ['issuerTitle', 'issuer_title'],
                    'account_name' => ['accountName', 'account_name'],
                    'account_number' => ['accountNumber', 'account_number'],
                    'invoice_footer' => ['invoiceFooter', 'invoice_footer'],
                ];

                foreach ($map as $column => $keys) {
                    foreach ($keys as $key) {
                        if (array_key_exists($key, $data)) {
                            $value = $data[$key];
                            $updatePayload[$column] = $column === 'currency' && is_string($value)
                                ? strtoupper($value)
                                : $value;
                            break;
                        }
                    }
                }
            }

            $invoice->update($updatePayload);

            if (array_key_exists('items', $data) && is_array($data['items'])) {
                $previousItems = $invoice->items()
                    ->get(['product_id', 'quantity'])
                    ->map(fn ($item) => [
                        'product_id' => (int) $item->product_id,
                        'quantity' => (int) $item->quantity,
                    ])
                    ->all();

                $this->applyStockDeltas((int) $invoice->user_id, $previousItems, $data['items']);

                $invoice->items()->delete();
                $invoice->items()->createMany($data['items']);
            }

            if (array_key_exists('taxes', $data) && is_array($data['taxes'])) {
                $invoice->taxes()->delete();
                $invoice->taxes()->createMany($this->normalizeTaxes($data['taxes']));
            }

            return $this->hydrateRelations($invoice->fresh());
        });
    }

    public function delete(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $existingItems = $invoice->items()
                ->get(['product_id', 'quantity'])
                ->map(fn ($item) => [
                    'product_id' => (int) $item->product_id,
                    'quantity' => (int) $item->quantity,
                ])
                ->all();

            if ($existingItems !== []) {
                $this->applyStockDeltas((int) $invoice->user_id, $existingItems, []);
            }

            /** @var Filesystem $disk */
            $disk = Storage::disk('public');
            $dir = "invoices/{$invoice->id}";
            if ($disk->exists($dir)) {
                $disk->deleteDirectory($dir);
            }

            $invoice->items()->delete();
            $invoice->taxes()->delete();
            $invoice->delete();
        });
    }

    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $oldItems
     * @param  array<int, array{product_id: int|string, quantity: int|string}>  $newItems
     */
    private function applyStockDeltas(int $userId, array $oldItems, array $newItems): void
    {
        $requestedByProduct = [];

        foreach ($oldItems as $item) {
            $productId = (int) $item['product_id'];
            $requestedByProduct[$productId] = ($requestedByProduct[$productId] ?? 0) - (int) $item['quantity'];
        }

        foreach ($newItems as $item) {
            $productId = (int) $item['product_id'];
            $requestedByProduct[$productId] = ($requestedByProduct[$productId] ?? 0) + (int) $item['quantity'];
        }

        ksort($requestedByProduct);

        foreach ($requestedByProduct as $productId => $deltaToDeduct) {
            if ($deltaToDeduct === 0) {
                continue;
            }

            $product = Product::query()
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->findOrFail($productId);

            $newStock = (int) $product->stock - $deltaToDeduct;

            if ($newStock < 0) {
                throw ValidationException::withMessages([
                    'items' => ["Insufficient stock for {$product->name}. Available: {$product->stock}."],
                ]);
            }

            $product->update(['stock' => $newStock]);
        }
    }

    private function normalizeTaxes(array $taxes): array
    {
        return array_map(fn (array $tax) => [
            'name' => $tax['name'],
            'rate' => $tax['rate'],
        ], $taxes);
    }

    private function snapshotAsset(
        Filesystem $disk,
        ?string $sourcePath,
        string $destinationBase
    ): ?string {
        if (! $sourcePath || ! $disk->exists($sourcePath)) {
            return null;
        }

        $ext = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION) ?: 'png');
        $targetPath = "{$destinationBase}.{$ext}";

        $disk->copy($sourcePath, $targetPath);

        return $targetPath;
    }
}