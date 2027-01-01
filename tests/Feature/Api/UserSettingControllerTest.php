<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserSettingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_access_settings_endpoints(): void
    {
        $this->getJson('/api/v1/settings')->assertUnauthorized();
        $this->putJson('/api/v1/settings', [])->assertUnauthorized();
        $this->patchJson('/api/v1/settings', [])->assertUnauthorized();
        $this->postJson('/api/v1/settings', [])->assertUnauthorized();
    }

    public function test_show_resolves_default_settings_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.user_id', $user->id)
            ->assertJsonPath('data.currency', 'NGN')
            ->assertJsonPath('data.theme', 'system')
            ->assertJsonPath('data.locale', 'en');

        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id]);
    }

    public function test_update_persists_fields_uploads_media_and_removes_assets(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $logo = UploadedFile::fake()->image('logo.png', 200, 200);
        $signature = UploadedFile::fake()->image('sig.png', 400, 150);

        $response = $this->post('/api/v1/settings', [
            'company_name' => 'Appspot Engineering',
            'theme' => 'dark',
            'brand_color' => '#0F766E',
            'currency' => 'USD',
            'issuer_name' => 'Ada Obi',
            'issuer_title' => 'Managing Director',
            'account_name' => 'Appspot Operations',
            'account_number' => '0123456789',
            'invoice_footer' => "Thank you.\nPay within 14 days.",
            'locale' => 'en',
            'logo' => $logo,
            'signature' => $signature,
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('data.company_name', 'Appspot Engineering')
            ->assertJsonPath('data.theme', 'dark')
            ->assertJsonPath('data.currency', 'USD');

        $setting = UserSetting::where('user_id', $user->id)->firstOrFail();
        $this->assertNotNull($setting->logo_path);
        $this->assertNotNull($setting->signature_path);
        Storage::disk('public')->assertExists($setting->logo_path);
        Storage::disk('public')->assertExists($setting->signature_path);

        $this->patchJson('/api/v1/settings', [
            'remove_logo' => true,
            'remove_signature' => true,
        ])->assertOk()
            ->assertJsonPath('data.logo_path', null)
            ->assertJsonPath('data.signature_path', null);

        Storage::disk('public')->assertMissing($setting->logo_path);
        Storage::disk('public')->assertMissing($setting->signature_path);
    }

    public function test_update_rejects_invalid_brand_color_currency_or_oversized_media(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $oversizedLogo = UploadedFile::fake()->image('huge.png', 2048, 2048);

        $this->putJson('/api/v1/settings', [
            'brand_color' => 'not-a-hex',
            'currency' => 'JPY',
            'logo' => $oversizedLogo,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['brand_color', 'currency', 'logo']);
    }
}