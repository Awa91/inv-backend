<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountDeletionRequestFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_and_confirm_account_deletion_flow(): void
    {
        $user = User::factory()->create([
            'email' => 'owner@example.com',
        ]);

        UserProfile::create([
            'user_id' => $user->id,
            'full_name' => 'Account Owner',
            'archived_email' => $user->email,
        ]);

        $this->postJson('/api/v1/privacy/account-deletion-requests', [
            'email' => 'owner@example.com',
            'reason' => 'No longer needed',
        ])->assertAccepted();

        $rawToken = Str::random(64);
        $requestId = DB::table('account_deletion_requests')->insertGetId([
            'user_id' => $user->id,
            'email_hash' => hash('sha256', 'owner@example.com'),
            'reason' => 'No longer needed',
            'token_hash' => hash('sha256', $rawToken),
            'status' => 'pending_verification',
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/privacy/account-deletion-requests/confirm', [
            'token' => $rawToken,
        ])->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);

        $auditRow = DB::table('account_deletion_requests')->where('id', $requestId)->first();
        $this->assertNotNull($auditRow);
        $this->assertSame('completed', $auditRow->status);
        $this->assertNotNull($auditRow->completed_at);
    }

    public function test_confirm_rejects_expired_token(): void
    {
        $rawToken = Str::random(64);

        DB::table('account_deletion_requests')->insert([
            'user_id' => null,
            'email_hash' => hash('sha256', 'expired@example.com'),
            'token_hash' => hash('sha256', $rawToken),
            'status' => 'pending_verification',
            'expires_at' => now()->subMinutes(5),
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        $this->postJson('/api/v1/privacy/account-deletion-requests/confirm', [
            'token' => $rawToken,
        ])->assertStatus(422);
    }
}