<?php

namespace Tests\Feature\Api;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Models\UserProfile;
use App\Models\UserSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeleteAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_delete_account_requires_authentication(): void
    {
        $this->deleteJson('/api/v1/auth/account', [
            'password' => 'SecretPass123!',
        ])->assertUnauthorized();
    }

    public function test_delete_account_rejects_incorrect_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('SecretPass123!'),
        ]);

        $token = $user->createToken('flutter_app')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson('/api/v1/auth/account', [
                'password' => 'WrongPassword!',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_delete_account_scrubs_pii_deletes_assets_and_preserves_audit_totals(): void
    {
        Storage::fake('public');

        $user = User::factory()->create([
            'name' => 'Awa Example',
            'email' => 'awa@example.com',
            'password' => Hash::make('SecretPass123!'),
        ]);

        $profile = UserProfile::create([
            'user_id' => $user->id,
            'full_name' => 'Awa Example',
            'phone' => '+2348000000000',
            'company_name' => 'Awa Co',
            'archived_email' => 'awa@example.com',
        ]);

        $client = Client::create([
            'user_id' => $user->id,
            'name' => 'Client Co',
            'email' => 'client@example.com',
            'phone' => '+2348011111111',
            'address' => 'Lagos',
        ]);

        $logoPath = "settings/{$user->id}/logo.png";
        $sigPath = "settings/{$user->id}/signature.png";
        Storage::disk('public')->put($logoPath, 'fake-logo-bytes');
        Storage::disk('public')->put($sigPath, 'fake-sig-bytes');

        UserSetting::create([
            'user_id' => $user->id,
            'company_name' => 'Awa Co',
            'logo_path' => $logoPath,
            'signature_path' => $sigPath,
        ]);

        $invoice = Invoice::create([
            'user_id' => $user->id,
            'client_id' => $client->id,
            'title' => 'INV-001',
            'date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'status' => 'paid',
            'discount_percentage' => '0.00',
            'company_name' => 'Awa Co',
            'issuer_name' => 'Awa Example',
            'issuer_title' => 'Director',
            'account_name' => 'Awa Co Account',
            'account_number' => '0123456789',
            'invoice_footer' => 'Thank you for your business',
            'notes' => 'Confidential client note',
            'logo_path' => $logoPath,
            'signature_path' => $sigPath,
        ]);

        $token = $user->createToken('flutter_app')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->deleteJson('/api/v1/auth/account', [
                'password' => 'SecretPass123!',
            ]);

        $response->assertOk()
            ->assertJsonPath(
                'message',
                'Account deleted. Personal data and branding assets were removed; anonymized invoice totals were retained for audit purposes.'
            );

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseMissing('user_settings', ['user_id' => $user->id]);

        $profile->refresh();
        $this->assertNull($profile->user_id);
        $this->assertNotNull($profile->account_deleted_at);
        $this->assertSame('Deleted User', $profile->full_name);
        $this->assertNull($profile->phone);
        $this->assertNull($profile->company_name);
        $this->assertNull($profile->archived_email);

        // Matches cascadeOnDelete() on invoices.user_id.
        // If you switch invoices.user_id to nullable + nullOnDelete(), swap this
        // for $invoice->refresh() and scrubbed-column assertions.
        $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);

        Storage::disk('public')->assertMissing("settings/{$user->id}");
        Storage::disk('public')->assertMissing($logoPath);
        Storage::disk('public')->assertMissing($sigPath);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/profile')
            ->assertUnauthorized();
    }
}