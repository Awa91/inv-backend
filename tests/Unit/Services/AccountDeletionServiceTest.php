<?php

namespace Tests\Unit\Services;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\UserSetting;
use App\Services\AccountDeletionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountDeletionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_scrub_and_delete_anonymizes_profile_and_invoices_and_cleans_media(): void
    {
        Storage::fake('public');
        Carbon::setTestNow('2026-12-30 12:00:00');

        try {
            $user = User::factory()->create();
            $client = Client::create([
                'user_id' => $user->id,
                'name' => 'Client Co',
                'email' => 'client@example.com',
                'phone' => '+2348011111111',
                'address' => 'Lagos',
            ]);

            $profile = UserProfile::factory()->create([
                'user_id' => $user->id,
                'full_name' => 'Jane Doe',
                'phone' => '+2348000000000',
                'company_name' => 'Jane Studio',
                'archived_email' => 'jane@example.com',
            ]);

            UserSetting::factory()->create([
                'user_id' => $user->id,
                'logo_path' => "settings/{$user->id}/logo.png",
                'signature_path' => "settings/{$user->id}/signature.png",
            ]);

            $invoice = Invoice::factory()->create([
                'user_id' => $user->id,
                'client_id' => $client->id,
                'company_name' => 'Jane Studio',
                'issuer_name' => 'Jane Doe',
                'issuer_title' => 'Founder',
                'account_name' => 'Jane Doe',
                'account_number' => '0123456789',
                'invoice_footer' => 'Thank you',
                'notes' => 'Confidential note',
                'logo_path' => 'invoices/custom-logo.png',
                'signature_path' => 'invoices/custom-sig.png',
            ]);

            Storage::disk('public')->put("settings/{$user->id}/logo.png", 'logo');
            Storage::disk('public')->put("settings/{$user->id}/signature.png", 'sig');
            Storage::disk('public')->put('invoices/custom-logo.png', 'inv-logo');
            Storage::disk('public')->put('invoices/custom-sig.png', 'inv-sig');

            $user->createToken('api');

            app(AccountDeletionService::class)->scrubAndDelete($user);

            $this->assertDatabaseMissing('users', ['id' => $user->id]);
            $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
            $this->assertDatabaseMissing('user_settings', ['user_id' => $user->id]);

            $profile->refresh();
            $this->assertNull($profile->user_id);
            $this->assertSame('Deleted User', $profile->full_name);
            $this->assertNull($profile->archived_email);
            $this->assertSame('2026-12-30 12:00:00', $profile->account_deleted_at?->format('Y-m-d H:i:s'));

            // Matches current cascadeOnDelete() on invoices.user_id.
            // If you switch invoices.user_id to nullable + nullOnDelete(), swap this
            // for $invoice->refresh() and scrubbed-row assertions.
            $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);

            Storage::disk('public')->assertMissing("settings/{$user->id}");
            Storage::disk('public')->assertMissing('invoices/custom-logo.png');
            Storage::disk('public')->assertMissing('invoices/custom-sig.png');
        } finally {
            Carbon::setTestNow();
        }
    }
}