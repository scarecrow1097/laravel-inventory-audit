<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class ProvisionSuperAdmin extends Command
{
    protected $signature = 'app:provision-super-admin';

    protected $description = 'Interactively create the first local Super Admin account';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('This command is available only when APP_ENV=local.');

            return self::FAILURE;
        }

        $superAdminRole = Role::where('name', 'Super Admin')
            ->where('guard_name', 'web')
            ->first();

        if ($superAdminRole && $superAdminRole->users()->exists()) {
            $this->error('A Super Admin account already exists.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Name'));
        $email = strtolower(trim((string) $this->ask('Email')));
        $username = trim((string) $this->ask('Username'));

        if (
            $name === ''
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || $username === ''
            || User::where('email', $email)->exists()
            || User::where('username', $username)->exists()
        ) {
            $this->error('Enter a name, a valid unused email address, and an unused username.');

            return self::FAILURE;
        }

        $password = $this->secret('Password');
        $confirmation = $this->secret('Confirm password');

        if ($password === '' || $password !== $confirmation) {
            $this->error('The password must be non-empty and both entries must match.');

            return self::FAILURE;
        }

        if (! $this->confirm("Create the first Super Admin account for {$email}?", false)) {
            $this->info('Super Admin provisioning cancelled.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($name, $email, $username, $password): void {
            $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'username' => $username,
                'password' => Hash::make($password),
            ]);
            $user->email_verified_at = now();
            $user->save();
            $user->assignRole($role);
        });

        $this->info('The first Super Admin account was created.');

        return self::SUCCESS;
    }
}
