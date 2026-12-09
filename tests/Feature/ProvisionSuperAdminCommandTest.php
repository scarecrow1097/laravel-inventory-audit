<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProvisionSuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_interactive_command_creates_first_super_admin_who_can_log_in(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $name = 'First Local Administrator';
        $email = 'first-admin-'.Str::uuid().'@example.test';
        $username = 'first-admin-'.Str::random(12);
        $password = Str::random(48).'Aa9!';

        $this->artisan('app:provision-super-admin')
            ->expectsQuestion('Name', $name)
            ->expectsQuestion('Email', $email)
            ->expectsQuestion('Username', $username)
            ->expectsQuestion('Password', $password)
            ->expectsQuestion('Confirm password', $password)
            ->expectsConfirmation("Create the first Super Admin account for {$email}?", 'yes')
            ->expectsOutputToContain('The first Super Admin account was created.')
            ->assertExitCode(0);

        $user = User::where('email', $email)->firstOrFail();
        $this->assertSame($username, $user->username);
        $this->assertTrue($user->hasRole('Super Admin'));
        $this->assertNotNull($user->email_verified_at);

        $this->app->detectEnvironment(fn (): string => 'testing');
        $this->post('/login', ['email' => $email, 'password' => $password])
            ->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')->assertOk();
    }

    public function test_provision_command_refuses_to_run_outside_local_environment(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->artisan('app:provision-super-admin')
            ->expectsOutput('This command is available only when APP_ENV=local.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }
}
