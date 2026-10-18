<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Ai\AiCreditLedgerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class GrantLocalAiTutorAccess extends Command
{
    protected $signature = 'exampilot:grant-local-ai-access {email : Email address of the local account to grant access to}';

    protected $description = 'Grant local development AI tutor access and five starter credits to one account';

    public function handle(AiCreditLedgerService $credits): int
    {
        if (! app()->environment('local')) {
            $this->error('This command can only run when APP_ENV=local.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', (string) $this->argument('email'))->first();
        if ($user === null) {
            $this->error('No account was found with that email address.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($user, $credits): void {
            $user->entitlements()->firstOrCreate([
                'entitlement_key' => 'ai.tutor',
                'source_type' => 'admin',
                'source_id' => 'local-dev',
            ], [
                'value' => null,
                'starts_at' => now(),
                'status' => 'active',
            ]);

            $credits->grant(
                $user,
                15,
                'local-ai-starter',
                'local_dev',
                (string) $user->id,
                'Local development tutor credits',
            );
        });

        $this->info("Local AI tutor access is ready for {$user->email} with five starter credits.");

        return self::SUCCESS;
    }
}
