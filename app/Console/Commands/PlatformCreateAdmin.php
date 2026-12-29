<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Support\AuditTrail;
use App\Support\PlatformAuditEvents;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class PlatformCreateAdmin extends Command
{
    protected $signature = 'platform:create-admin {--email=} {--name=}';

    protected $description = 'Create a platform administrator account';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Name');
        $email = $this->option('email') ?: $this->ask('Email');
        $password = $this->secret('Password (min 12 characters)');

        if (! $name || ! $email || ! $password) {
            $this->error('Name, email and password are required.');

            return self::FAILURE;
        }

        if (mb_strlen($password) < 12) {
            $this->error('Password must be at least 12 characters.');

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'is_platform_admin' => true,
        ]);

        $user->forceFill(['email_verified_at' => now()])->saveQuietly();

        AuditTrail::record(
            $user,
            null,
            PlatformAuditEvents::ADMIN_CREATED,
            [],
            ['email' => $user->email],
        );

        $this->info("Platform admin created: {$user->email}");
        $this->info('Two-factor authentication setup is required at first platform login.');

        return self::SUCCESS;
    }
}
