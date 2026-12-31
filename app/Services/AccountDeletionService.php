<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;


//Here is the clean, production-ready app/Services/AccountDeletionService.php 
// aligned with your current schema (user_profiles.archived_email nullable, 
// user_settings cascade/explicit delete, invoices with the scrubbing columns, and post-commit media cleanup):

class AccountDeletionService
{
    public function scrubAndDelete(User $user): void
    {
        $userId = $user->id;
        $disk = Storage::disk('public');

        // 1. Collect referenced media paths before mutating/deleting database records.
        $mediaPaths = [];

        $setting = $user->setting()->first();
        if ($setting) {
            foreach (['logo_path', 'signature_path'] as $column) {
                $path = $setting->{$column} ?? null;
                if (is_string($path) && trim($path) !== '' && ! str_starts_with($path, 'http')) {
                    $mediaPaths[] = $this->normalizeRelativePath($path);
                }
            }
        }

        $invoiceMediaPaths = Invoice::where('user_id', $userId)
            ->get(['logo_path', 'signature_path'])
            ->flatMap(fn (Invoice $invoice) => [$invoice->logo_path, $invoice->signature_path])
            ->filter(fn ($path) => is_string($path) && trim($path) !== '' && ! str_starts_with($path, 'http'))
            ->map(fn (string $path) => $this->normalizeRelativePath($path))
            ->all();

        $mediaPaths = array_values(array_unique(array_filter([
            ...$mediaPaths,
            ...$invoiceMediaPaths,
        ])));

        // 2. Scrub PII, revoke tokens, and remove the User atomically.
        DB::transaction(function () use ($user, $userId): void {
            UserProfile::where('user_id', $userId)->update([
                'user_id' => null,
                'full_name' => 'Deleted User',
                'phone' => null,
                'company_name' => null,
                'avatar_url' => null,
                'archived_email' => null,
                'account_deleted_at' => now(),
            ]);

            Invoice::where('user_id', $userId)->update([
                'company_name' => 'Anonymized Entity',
                'issuer_name' => null,
                'issuer_title' => null,
                'account_name' => null,
                'account_number' => null,
                'invoice_footer' => null,
                'notes' => null,
                'logo_path' => null,
                'signature_path' => null,
            ]);

            $user->setting()->delete();
            $user->tokens()->delete();
            $user->delete();
        });

        // 3. Delete public disk files only after the transaction commits.
        $userDir = "settings/{$userId}";
        if ($disk->exists($userDir)) {
            $disk->deleteDirectory($userDir);
        }

        foreach ($mediaPaths as $path) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    private function normalizeRelativePath(string $path): string
    {
        $normalized = ltrim(trim($path), '/');

        // Guard against accidental public-disk URL/prefix duplication.
        if (str_starts_with($normalized, 'storage/')) {
            $normalized = substr($normalized, strlen('storage/'));
        }

        return $normalized;
    }
}