<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * php artisan admin:create staff@example.com "Nur Reviewer" --role=reviewer
 *
 * Creates a staff account for the admin panel with a strong random password (shown once).
 * Roles: super, reviewer, finance (see AppServiceProvider for what each may do).
 */
class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email} {name} {--role=reviewer : super (= Admin, can do everything), reviewer or finance}';

    protected $description = 'Create an admin panel account with a role and a random password';

    public function handle(): int
    {
        $role = $this->option('role');
        if (! array_key_exists($role, User::ADMIN_ROLES)) {
            $this->error('Role must be one of: '.implode(', ', array_keys(User::ADMIN_ROLES)));

            return self::FAILURE;
        }
        if (User::where('email', $this->argument('email'))->exists()) {
            $this->error('That email is already registered.');

            return self::FAILURE;
        }

        $password = Str::password(16, symbols: false);
        $user = User::create(['name' => $this->argument('name'), 'email' => $this->argument('email'), 'password' => $password]);
        $user->forceFill([
            'role' => User::ROLE_ADMIN,
            'admin_role' => $role,
            'verification_status' => User::VERIFICATION_VERIFIED,
        ])->save();

        $this->info("Created {$user->email} as ".User::ADMIN_ROLES[$role].'.');
        $this->line("Password: {$password}");
        $this->warn('Shown only once. Give it to the staff member; they can change it under Profile (top right).');

        return self::SUCCESS;
    }
}
