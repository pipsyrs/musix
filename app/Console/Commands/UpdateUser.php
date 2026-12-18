<?php

namespace App\Console\Commands;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;

class UpdateUser extends Command
{
    protected $signature = 'user:set {email : Email of the account}
        {--role= : superadmin or user}
        {--status= : active or blocked}';

    protected $description = 'Change the role or account status of a user';

    public function handle(): int
    {
        $changes = array_filter([
            'role' => $this->pick(Role::class, 'role'),
            'status' => $this->pick(AccountStatus::class, 'status'),
        ]);
        if ($changes === [] || in_array(false, $changes, true)) {
            if ($changes === []) {
                $this->error('Pass --role and/or --status.');
            }

            return self::INVALID;
        }

        $user = User::where('email', strtolower($this->argument('email')))->first();
        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $user->forceFill($changes)->save();
        $this->info("{$user->email}: role {$user->role->value}, status {$user->status->value}.");

        return self::SUCCESS;
    }

    /** @param class-string<\BackedEnum> $enum */
    private function pick(string $enum, string $option): \BackedEnum|false|null
    {
        $value = $this->option($option);
        if ($value === null) {
            return null;
        }

        return $enum::tryFrom(strtolower($value)) ?? tap(false, fn () => $this->error(
            "--{$option} must be one of: ".implode(', ', array_column($enum::cases(), 'value')).'.'
        ));
    }
}
