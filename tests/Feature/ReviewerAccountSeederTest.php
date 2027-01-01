<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use App\Models\UserProfile;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ReviewerAccountSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReviewerAccountSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_skips_when_env_credentials_are_missing(): void
    {
        putenv('REVIEWER_EMAIL=');
        putenv('REVIEWER_PASSWORD=');
        $_ENV['REVIEWER_EMAIL'] = '';
        $_ENV['REVIEWER_PASSWORD'] = '';

        $this->seed(ReviewerAccountSeeder::class);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_seeder_creates_verified_reviewer_and_frozen_invoices_idempotently(): void
    {
        $email = 'reviewer@example.com';
        $password = 'ReviewerStrongPass!2026';

        putenv("REVIEWER_EMAIL={$email}");
        putenv("REVIEWER_PASSWORD={$password}");
        $_ENV['REVIEWER_EMAIL'] = $email;
        $_ENV['REVIEWER_PASSWORD'] = $password;

        $this->seed(ReviewerAccountSeeder::class);
        $this->seed(ReviewerAccountSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_profiles', 1);
        $this->assertDatabaseCount('invoices', 2);

        $user = User::query()->where('email', $email)->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check($password, $user->password));

        $profile = UserProfile::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('Awa & Iosif Ltd', $profile->company_name);
        $this->assertNull($profile->account_deleted_at);

        $setting = $user->setting()->firstOrFail();
        $this->assertSame('#10B981', $setting->brand_color);
        $this->assertSame('NGN', $setting->currency);
        $this->assertNull($setting->logo_path);
        $this->assertNull($setting->signature_path);

        $inv1 = Invoice::query()
            ->where('user_id', $user->id)
            ->where('invoice_number', 'INV-REVIEW-001')
            ->firstOrFail();
        $this->assertSame('Awa & Iosif Ltd', $inv1->company_name);
        $this->assertSame('#10B981', $inv1->brand_color);
        $this->assertSame('107500.00', (string) $inv1->total);

        $inv2 = Invoice::query()
            ->where('user_id', $user->id)
            ->where('invoice_number', 'INV-REVIEW-002')
            ->firstOrFail();
        $this->assertSame('268750.00', (string) $inv2->total);
    }

public function test_database_seeder_respects_production_guard_and_override(): void
    {
        $email = 'prod-reviewer@example.com';
        $password = 'ReviewerStrongPass!2026';

        putenv("REVIEWER_EMAIL={$email}");
        putenv("REVIEWER_PASSWORD={$password}");
        putenv('ALLOW_REVIEWER_SEED=false');
        $_ENV['REVIEWER_EMAIL'] = $email;
        $_ENV['REVIEWER_PASSWORD'] = $password;
        $_ENV['ALLOW_REVIEWER_SEED'] = 'false';

        $this->app['env'] = 'production';
        $this->artisan('db:seed', [
            '--class' => DatabaseSeeder::class,
            '--force' => true,
        ])->assertExitCode(0);
        $this->assertDatabaseMissing('users', ['email' => $email]);

        putenv('ALLOW_REVIEWER_SEED=true');
        $_ENV['ALLOW_REVIEWER_SEED'] = 'true';
        $this->artisan('db:seed', [
            '--class' => DatabaseSeeder::class,
            '--force' => true,
        ])->assertExitCode(0);
        $this->assertDatabaseHas('users', ['email' => $email]);
    }
}