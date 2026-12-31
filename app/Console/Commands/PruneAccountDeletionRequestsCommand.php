<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneAccountDeletionRequestsCommand extends Command
{
    protected $signature = 'privacy:prune-deletion-requests';

    protected $description = 'Null token_hash and expire stale pending account deletion requests';

    public function handle(): int
    {
        $now = now();

        $expiredCount = DB::table('account_deletion_requests')
            ->where('status', 'pending_verification')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->update([
                'token_hash' => null,
                'status' => 'expired',
                'updated_at' => $now,
            ]);

        // Also clear any leftover token_hash on already-expired or completed rows.
        DB::table('account_deletion_requests')
            ->whereIn('status', ['expired', 'completed'])
            ->whereNotNull('token_hash')
            ->update([
                'token_hash' => null,
                'updated_at' => $now,
            ]);

        $this->info("Expired {$expiredCount} pending account deletion request(s).");

        return self::SUCCESS;
    }
}
