<?php

namespace App\Console\Commands;

use App\Models\PlatformActivity;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Creates a Short Teams staff user for the staff console, on a server where the demo seeders must never run.
 * The password is asked for and never taken as an argument, so it stays out of shell history.
 */
#[Signature('platform:create-staff {email : Sign-in email} {name : Full name} {--role=ops : ops or support} {--billing : Allow changing billing (ops only)}')]
#[Description('Create a staff console user (Short Teams staff, not a customer)')]
class CreateStaffUser extends Command
{
    public function handle(): int
    {
        $role = (string) $this->option('role');
        $billing = (bool) $this->option('billing');

        $validator = Validator::make(
            ['email' => $this->argument('email'), 'name' => $this->argument('name'), 'role' => $role],
            ['email' => ['required', 'email', 'max:255', 'unique:users,email'], 'name' => ['required', 'string', 'max:255'], 'role' => ['required', 'in:ops,support']],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        if ($billing && $role !== 'ops') {
            $this->error('Only ops staff can manage billing.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (at least 12 characters, letters, numbers and symbols)');
        $passwordCheck = Validator::make(['password' => $password], ['password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()->symbols()]]);
        if ($passwordCheck->fails()) {
            $this->error($passwordCheck->errors()->first('password'));

            return self::FAILURE;
        }
        if ($this->secret('Repeat the password') !== $password) {
            $this->error('The passwords do not match.');

            return self::FAILURE;
        }

        $user = User::query()->create(['name' => $this->argument('name'), 'email' => $this->argument('email'), 'password' => $password]);
        $user->forceFill(['platform_role' => $role, 'can_manage_billing' => $billing, 'email_verified_at' => now()])->save();

        PlatformActivity::record('staff.created', "Staff user {$user->email} created from the command line ({$role})", targetUserId: $user->id);

        $this->info("Staff user {$user->email} created ({$role}".($billing ? ', billing' : '').'). Sign in at '.config('app.admin_url').'/login');

        return self::SUCCESS;
    }
}
