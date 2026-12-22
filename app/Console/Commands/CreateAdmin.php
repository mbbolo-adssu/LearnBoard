<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Create the first super admin on a new server (or reset a super admin's password). There are no default accounts. */
class CreateAdmin extends Command
{
    protected $signature = 'learnboard:admin {email : Sign-in email} {--name= : Full name} {--generate : Make a random password and show it once}';

    protected $description = 'Create a super admin account, or set a new password for an existing one';

    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }
        $user = User::where('email', $email)->first();
        if ($user && $user->role !== 'super_admin' && ! $this->confirm("{$email} is a {$user->role}. Make this account a super admin?")) {
            return self::FAILURE;
        }

        if ($this->option('generate') || ! $this->input->isInteractive()) {
            $password = Str::password(16, symbols: false);
            $shown = true;
        } else {
            $password = (string) $this->secret('Password (at least 12 characters)');
            if (mb_strlen($password) < 12 || $password !== (string) $this->secret('Type it again')) {
                $this->error('The passwords do not match or are shorter than 12 characters.');

                return self::FAILURE;
            }
            $shown = false;
        }

        $name = $this->option('name') ?: ($user?->name ?? (string) $this->ask('Full name', 'System Administrator'));
        $user ??= new User(['email' => $email]);
        $user->fill(['name' => $name, 'password' => Hash::make($password), 'role' => 'super_admin', 'status' => 'active']);
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
        AuditLog::record('admin.created_from_console', $user);

        $this->info(($user->wasRecentlyCreated ? 'Created' : 'Updated').' super admin '.$email.'.');
        if ($shown) {
            $this->warn('Password (shown once, change it after signing in): '.$password);
        }

        return self::SUCCESS;
    }
}
