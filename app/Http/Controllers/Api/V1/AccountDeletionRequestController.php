<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\AccountDeletionVerificationMail;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AccountDeletionRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc', 'max:255'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $email = Str::lower(trim($validated['email']));
        $user = User::query()->where('email', $email)->first();

        $rawToken = Str::random(64);
        $requestId = DB::table('account_deletion_requests')->insertGetId([
            'user_id' => $user?->id,
            'email_hash' => hash('sha256', $email),
            'reason' => $validated['reason'] ?? null,
            'token_hash' => hash('sha256', $rawToken),
            'status' => $user ? 'pending_verification' : 'unmatched_intake',
            'expires_at' => now()->addMinutes(60),
            'ip_hash' => hash('sha256', (string) $request->ip()),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($user) {
            $verifyUrl = config('app.url').'/account-deletion/confirm?token='.urlencode($rawToken);
            Mail::to($user->email)->send(
                new AccountDeletionVerificationMail($verifyUrl, $requestId)
            );
        } else {
            $inbox = config('services.privacy.inbox');
            if ($inbox) {
                Mail::raw(
                    'Unmatched deletion inquiry #'.$requestId.' (email_hash='.hash('sha256', $email).').',
                    fn ($m) => $m->to($inbox)->subject('Account Deletion Intake (Unmatched)')
                );
            }
        }

        return response()->json([
            'message' => 'If an active account matches that email, a verification link has been sent to confirm deletion.',
        ], 202);
    }

    public function confirm(
        Request $request,
        AccountDeletionService $deletionService,
    ): JsonResponse {
        $validated = $request->validate([
            'token' => ['required', 'string', 'size:64'],
        ]);

        $tokenHash = hash('sha256', $validated['token']);
        $completedAt = now();

        $outcome = DB::transaction(function () use ($tokenHash, $completedAt, $deletionService): array {
            $record = DB::table('account_deletion_requests')
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $record) {
                return [422, 'Invalid or expired deletion token.'];
            }

            if ($record->status === 'completed') {
                return [409, 'This deletion request has already been completed.'];
            }

            if (
                $record->status !== 'pending_verification' ||
                ! $record->expires_at ||
                now()->greaterThanOrEqualTo($record->expires_at)
            ) {
                DB::table('account_deletion_requests')
                    ->where('id', $record->id)
                    ->update([
                        'token_hash' => null,
                        'status' => 'expired',
                        'updated_at' => now(),
                    ]);

                return [422, 'Invalid or expired deletion token.'];
            }

            $user = $record->user_id ? User::query()->find($record->user_id) : null;
            if ($user) {
                $deletionService->scrubAndDelete($user);
            }

            DB::table('account_deletion_requests')
                ->where('id', $record->id)
                ->update([
                    'user_id' => null,
                    'token_hash' => null,
                    'status' => 'completed',
                    'completed_at' => $completedAt,
                    'updated_at' => $completedAt,
                ]);

            return [
                200,
                'Account deleted. Personal data and branding assets were removed; anonymized invoice totals were retained for audit purposes.',
            ];
        });

        [$status, $message] = $outcome;

        return response()->json(['message' => $message], $status);
    }
}