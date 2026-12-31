<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountDeletionFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithAssetsAndInvoice(string $email = 'owner@example.com'): array
    {
        Storage::fake('public');

        $user = User::create([
            'name' => 'Awa Owner',
            'email' => $email,
            'password' => Hash::make('SecretPass123!'),
        ]);

        UserProfile::create([
            'user_id' => $user->id,
            'full_name' => 'Awa Owner',
            'phone' => '+2348000000000',
            'company_name' => 'Awa & Iosif Ltd',
            'archived_email' => $email,
        ]);

        $client = Client::create([
            'user_id' => $user->id,
            'name' => 'Client Co',
            'email' => 'client@example.com',
            'phone' => '+2348011111111',
            'address' => 'Victoria Island, Lagos',
        ]);

        $logoPath = "settings/{$user->id}/logo.png";
        $sigPath = "settings/{$user->id}/signature.png";
        Storage::disk('public')->put($logoPath, 'fake-logo');
        Storage::disk('public')->put($sigPath, 'fake-sig');

        $user->setting()->create([
            'theme' => 'system',
            'brand_color' => '#10B981',
            'currency' => 'NGN',
            'locale' => 'en',
            'logo_path' => $logoPath,
            'signature_path' => $sigPath,
        ]);

        $invoice = Invoice::create([
            'user_id' => $user->id,
            'client_id' => $client->id,
            'title' => 'Retainer',
            'date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'discount_percentage' => 0,
            'status' => 'pending',
            'company_name' => 'Awa & Iosif Ltd',
            'issuer_name' => 'Awa Owner',
            'issuer_title' => 'Director',
            'account_name' => 'Awa & Iosif Ltd',
            'account_number' => '0123456789',
            'invoice_footer' => 'Thank you for your business',
            'notes' => 'Confidential client note',
            'logo_path' => $logoPath,
            'signature_path' => $sigPath,
        ]);

        return [$user, $invoice, $logoPath, $sigPath];
    }

    public function test_in_app_delete_account_scrubs_pii_and_deletes_assets(): void
    {
        [$user, $invoice, $logoPath, $sigPath] = $this->createUserWithAssetsAndInvoice();
        $token = $user->createToken('flutter_app')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/delete-account', ['password' => 'WrongPass!'])
            ->assertStatus(422);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertTrue(Storage::disk('public')->exists($logoPath));

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/delete-account', ['password' => 'SecretPass123!'])
            ->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertFalse(Storage::disk('public')->exists("settings/{$user->id}"));
        $this->assertFalse(Storage::disk('public')->exists($logoPath));
        $this->assertFalse(Storage::disk('public')->exists($sigPath));

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => null,
            'full_name' => 'Deleted User',
            'phone' => null,
            'company_name' => null,
            'archived_email' => null,
        ]);

        $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);
    }

    public function test_web_token_confirmation_scrubs_once_and_rejects_replay(): void
    {
        [$user, $invoice] = $this->createUserWithAssetsAndInvoice('web-delete@example.com');
        $rawToken = Str::random(64);
        $emailHash = hash('sha256', 'web-delete@example.com');

        DB::table('account_deletion_requests')->insert([
            'user_id' => $user->id,
            'email_hash' => $emailHash,
            'reason' => 'Closing account',
            'token_hash' => hash('sha256', $rawToken),
            'status' => 'pending_verification',
            'expires_at' => now()->addMinutes(60),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/privacy/account-deletion-requests/confirm', [
            'token' => $rawToken,
        ])->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);
        $this->assertDatabaseHas('account_deletion_requests', [
            'email_hash' => $emailHash,
            'user_id' => null,
            'token_hash' => null,
            'status' => 'completed',
        ]);

        $row = DB::table('account_deletion_requests')->where('email_hash', $emailHash)->first();
        $this->assertNotNull($row?->completed_at);

        $replay = $this->postJson('/api/v1/privacy/account-deletion-requests/confirm', [
            'token' => $rawToken,
        ]);
        $this->assertContains($replay->status(), [409, 422]);
    }

    public function test_expired_token_is_rejected_and_pruned_by_artisan_command(): void
    {
        [$user] = $this->createUserWithAssetsAndInvoice('expired@example.com');
        $rawToken = Str::random(64);
        $emailHash = hash('sha256', 'expired@example.com');

        DB::table('account_deletion_requests')->insert([
            'user_id' => $user->id,
            'email_hash' => $emailHash,
            'token_hash' => hash('sha256', $rawToken),
            'status' => 'pending_verification',
            'expires_at' => now()->subMinutes(5),
            'created_at' => now()->subMinutes(65),
            'updated_at' => now()->subMinutes(65),
        ]);

        Artisan::call('privacy:prune-deletion-requests');

        $this->assertDatabaseHas('account_deletion_requests', [
            'email_hash' => $emailHash,
            'token_hash' => null,
            'status' => 'expired',
        ]);

        $this->assertDatabaseHas('users', ['id' => $user->id]);

        $this->postJson('/api/v1/privacy/account-deletion-requests/confirm', [
            'token' => $rawToken,
        ])->assertStatus(422);
    }
}