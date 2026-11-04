<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\ContentPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class CreateAdminLogin extends Command
{
    protected $signature = 'exampilot:create-admin {email : Email address for the administrator login}';

    protected $description = 'Create an administrator login or grant admin access to an existing account';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        $existingUser = User::query()->where('email', $email)->first();
        if ($existingUser && ! $this->confirm("Grant administrator access to {$email}?", false)) {
            $this->info('No account changes were made.');

            return self::SUCCESS;
        }

        $name = $this->ask('Administrator name', $existingUser?->name);
        if (! is_string($name) || trim($name) === '') {
            $this->error('A name is required.');

            return self::FAILURE;
        }

        $password = $this->secret('Admin password (at least 12 characters)');
        $confirmation = $this->secret('Confirm admin password');
        if (! is_string($password) || strlen($password) < 12 || $password !== $confirmation) {
            $this->error('The password must be at least 12 characters and both entries must match.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($email, $name, $password): void {
            app(ContentPermissionsSeeder::class)->run();

            $user = User::query()->updateOrCreate(
                ['email' => $email],
                [
                    'name' => trim($name),
                    'password' => $password,
                    'status' => 'active',
                ],
            );
            $user->forceFill(['email_verified_at' => now()])->save();

            $administrator = Role::query()->where('name', 'administrator')->firstOrFail();
            $user->roles()->syncWithoutDetaching([$administrator->id]);
        });

        $this->info("Administrator login is ready for {$email}.");
        $this->line('Sign in at '.url('/admin/login').'.');
        $this->warn('First sign-in requires authenticator-based MFA setup. Keep the password private and change it if it was shared through an insecure channel.');

        return self::SUCCESS;
    }
}
