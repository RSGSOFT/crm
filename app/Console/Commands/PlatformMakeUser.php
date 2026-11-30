<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class PlatformMakeUser extends Command
{
    protected $signature = 'platform:make-user {email : Login of the person}
        {--name= : Their name; asked when omitted for a new person}
        {--admin : Platform admin: sees and manages every workspace}
        {--workspace= : Slug or id of a workspace to add the person to}
        {--role=operator : Role in that workspace: admin, ceo, head or operator}
        {--password : Ask for a new password for an existing person}';

    protected $description = 'Create a person who can log into /panel, or change their access';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));

        if (Validator::make(['email' => $email], ['email' => 'required|email'])->fails()) {
            $this->error('This is not a valid email address.');

            return self::FAILURE;
        }

        $role = WorkspaceRole::tryFrom((string) $this->option('role'));

        if ($role === null) {
            $this->error('The role must be one of: '.implode(', ', array_column(WorkspaceRole::cases(), 'value')).'.');

            return self::FAILURE;
        }

        $workspace = null;

        if ($this->option('workspace') !== null) {
            $key = (string) $this->option('workspace');
            $workspace = ctype_digit($key) ? Workspace::find((int) $key) : Workspace::where('slug', $key)->first();

            if ($workspace === null) {
                $this->error("Workspace [{$key}] not found.");

                return self::FAILURE;
            }
        }

        $user = User::where('email', $email)->first();
        $isNew = $user === null;

        if ($isNew && ! $this->option('admin') && $workspace === null) {
            $this->error('Give --admin or --workspace=<slug>: without one of them the person could not open anything.');

            return self::FAILURE;
        }

        if ($isNew) {
            $user = new User(['email' => $email]);
            $user->name = trim((string) ($this->option('name') ?: $this->ask('Name', $email)));
        } elseif ($this->option('name') !== null) {
            $user->name = trim((string) $this->option('name'));
        }

        if ($isNew || $this->option('password')) {
            $password = (string) $this->secret('Password (at least 10 characters)');

            if (Validator::make(['password' => $password], ['password' => ['required', Password::min(10)]])->fails()) {
                $this->error('The password must be at least 10 characters long.');

                return self::FAILURE;
            }

            $user->password = $password;
        }

        if ($this->option('admin')) {
            $user->is_platform_admin = true;
        }

        $user->save();

        if ($workspace !== null) {
            $user->workspaces()->syncWithoutDetaching([
                $workspace->id => ['role' => $role->value],
            ]);
        }

        $this->info(($isNew ? 'Created' : 'Updated').": {$user->name} <{$user->email}>".($user->is_platform_admin ? ' — platform admin' : ''));

        foreach ($user->workspaces()->get() as $membership) {
            $this->line("  {$membership->name}: {$membership->pivot->role}");
        }

        $this->line('Login page: '.route('panel.login'));

        return self::SUCCESS;
    }
}
